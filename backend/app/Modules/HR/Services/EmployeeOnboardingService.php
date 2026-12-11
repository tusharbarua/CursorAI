<?php

namespace App\Modules\HR\Services;

use App\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Modules\HR\Exceptions\EmployeeOnboardingException;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeLifecycleEvent;
use App\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Fully atomic employee onboarding: user create/link, employee, code, roles,
 * org links, lifecycle, photo/docs. Rolls back DB + cleans uploaded files on failure.
 * Never mutates emails (no numbered collision suffixes).
 */
class EmployeeOnboardingService
{
    public const ACCOUNT_NONE = 'none';

    public const ACCOUNT_CREATE_LOGIN = 'create_login';

    public const ACCOUNT_LINK_EXISTING = 'link_existing';

    /** @var list<string> */
    public const ASSIGNABLE_ROLES = [
        'director',
        'accounts',
        'sales',
        'procurement',
        'engineer',
        'store-manager',
        'hr',
        'viewer',
    ];

    public function __construct(
        protected NotificationService $notifications,
        protected HrEmployeeFileService $files,
        protected EmployeeDocumentService $documents,
        protected EmployeeService $employees,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{file: UploadedFile, document_type?: string, notes?: string|null}>  $documentUploads
     */
    public function onboard(
        int $organizationId,
        array $data,
        User $actor,
        ?UploadedFile $photo = null,
        array $documentUploads = [],
        ?string $idempotencyKey = null,
    ): Employee {
        $uploadedPaths = [];
        $correlationId = (string) Str::uuid();
        $stage = 'start';

        try {
            // Validate photo before creating User/Employee rows when a file is present.
            if ($photo) {
                $stage = 'photo_validation';
                $this->files->assertValidPhoto($photo);
            }

            return DB::transaction(function () use (
                $organizationId,
                $data,
                $actor,
                $photo,
                $documentUploads,
                $idempotencyKey,
                $correlationId,
                &$uploadedPaths,
                &$stage
            ) {
                // Serialize code generation + onboarding for this org (PostgreSQL).
                if (DB::getDriverName() === 'pgsql') {
                    DB::selectOne('SELECT pg_advisory_xact_lock(?)', [$organizationId]);
                }

                if ($idempotencyKey) {
                    $stage = 'idempotency_lookup';
                    $existing = $this->findIdempotentEmployee($organizationId, $idempotencyKey);
                    if ($existing) {
                        return $existing->load(['department', 'designationRelation', 'reportingManager', 'user']);
                    }
                }

                $accountMode = (string) ($data['account_mode'] ?? self::ACCOUNT_NONE);
                $roles = $this->normalizeRoles((array) ($data['roles'] ?? []));
                $loginPassword = $data['password'] ?? null;

                unset(
                    $data['account_mode'],
                    $data['roles'],
                    $data['password'],
                    $data['password_confirmation'],
                    $data['idempotency_key'],
                );

                $stage = 'account_'.$accountMode;
                $user = match ($accountMode) {
                    self::ACCOUNT_CREATE_LOGIN => $this->createLoginUser(
                        $organizationId,
                        $data,
                        $roles,
                        is_string($loginPassword) ? $loginPassword : null,
                        $actor,
                        $correlationId
                    ),
                    self::ACCOUNT_LINK_EXISTING => $this->resolveLinkableUser(
                        $organizationId,
                        isset($data['user_id']) ? (int) $data['user_id'] : null,
                        $roles
                    ),
                    self::ACCOUNT_NONE => null,
                    default => throw EmployeeOnboardingException::validation(
                        'Invalid account option.',
                        ['account_mode' => ['Choose Create New Login, Link Existing User, or None.']],
                        ['correlation_id' => $correlationId]
                    ),
                };

                // Org FK / manager checks after login create so failures roll back the user row too.
                $stage = 'org_fk_validation';
                $this->assertOrgScopedFks($organizationId, $data);
                $stage = 'reporting_manager_validation';
                $this->assertReportingManager($organizationId, $data['reporting_manager_id'] ?? null);

                if ($user) {
                    $data['user_id'] = $user->id;
                    if (empty($data['email'])) {
                        $data['email'] = $user->email;
                    }
                } else {
                    unset($data['user_id']);
                }

                $stage = 'employee_code';
                if (empty($data['employee_code'])) {
                    $data['employee_code'] = $this->employees->generateCode($organizationId);
                } else {
                    $this->assertUniqueEmployeeCode($organizationId, (string) $data['employee_code']);
                }

                $data['organization_id'] = $organizationId;
                $shouldOnboard = ($data['onboard'] ?? false) === true;
                unset($data['onboard']);

                if (! array_key_exists('is_active', $data)) {
                    $data['is_active'] = true;
                }

                $this->employees->syncSalaryTotalsPublic($data);

                if ($idempotencyKey && Schema::hasColumn('employees', 'onboarding_idempotency_key')) {
                    $data['onboarding_idempotency_key'] = $idempotencyKey;
                }

                $stage = 'employee_create';
                $employee = Employee::create($this->onlyFillable($data));

                if ($photo) {
                    $stage = 'photo_upload';
                    $photoMeta = $this->files->storePhoto($employee, $photo);
                    $uploadedPaths[] = $photoMeta['photo_path'];
                    $employee->update($photoMeta);
                }

                foreach ($documentUploads as $doc) {
                    if (! ($doc['file'] ?? null) instanceof UploadedFile) {
                        continue;
                    }
                    $stage = 'document_upload';
                    $document = $this->documents->upload(
                        $employee,
                        [
                            'document_type' => $doc['document_type'] ?? 'other',
                            'notes' => $doc['notes'] ?? null,
                        ],
                        $doc['file'],
                        (int) $actor->id
                    );
                    if ($document->file_path) {
                        $uploadedPaths[] = $document->file_path;
                    }
                }

                if ($user && $roles !== [] && $accountMode === self::ACCOUNT_CREATE_LOGIN) {
                    // Roles already assigned in createLoginUser; keep in sync if needed.
                    $stage = 'role_sync';
                    $user->syncRoles($roles);
                }

                if ($user) {
                    $stage = 'user_employee_code_sync';
                    $user->employee_code = $employee->employee_code;
                    if (! empty($data['phone']) && empty($user->phone)) {
                        $user->phone = $data['phone'];
                    }
                    $user->save();
                }

                if ($shouldOnboard) {
                    $stage = 'lifecycle_onboard';
                    EmployeeLifecycleEvent::create([
                        'organization_id' => $employee->organization_id,
                        'employee_id' => $employee->id,
                        'event_type' => 'onboarded',
                        'event_date' => $employee->join_date?->format('Y-m-d') ?? now()->toDateString(),
                        'description' => 'Employee onboarded',
                        'metadata' => ['correlation_id' => $correlationId],
                        'created_by' => $actor->id,
                    ]);
                    $this->notifications->notifyEmployeeOnboarded($organizationId, [
                        'employee_id' => $employee->id,
                        'employee_code' => $employee->employee_code,
                        'name' => $employee->full_name,
                    ], $actor->id);
                }

                AuditService::logSensitiveAction(
                    event: 'hr.employee.onboarded',
                    module: 'hr',
                    model: $employee,
                    newValues: [
                        'employee_id' => $employee->id,
                        'employee_code' => $employee->employee_code,
                        'email' => $employee->email,
                        'user_id' => $employee->user_id,
                        'account_mode' => $accountMode,
                        'roles' => $roles,
                        'is_active' => $employee->is_active,
                        'correlation_id' => $correlationId,
                    ],
                    description: "Employee {$employee->employee_code} onboarded by {$actor->email}"
                );

                return $employee->fresh(['department', 'designationRelation', 'reportingManager', 'user.roles']);
            });
        } catch (EmployeeOnboardingException $e) {
            $this->cleanupUploadedFiles($uploadedPaths);
            $this->logOnboardingFailure(
                $correlationId,
                $organizationId,
                $actor,
                $stage,
                'validation',
                $e,
                array_keys($e->fieldErrors()),
                rolledBack: true
            );
            throw $e->withCorrelationId($correlationId);
        } catch (InvalidArgumentException $e) {
            $this->cleanupUploadedFiles($uploadedPaths);
            $wrapped = EmployeeOnboardingException::validation(
                $e->getMessage(),
                ['photo' => [$e->getMessage()]],
                ['correlation_id' => $correlationId, 'rolled_back' => true]
            );
            $this->logOnboardingFailure(
                $correlationId,
                $organizationId,
                $actor,
                $stage,
                'photo_validation',
                $e,
                ['photo'],
                rolledBack: true
            );
            throw $wrapped->withCorrelationId($correlationId);
        } catch (Throwable $e) {
            $this->cleanupUploadedFiles($uploadedPaths);
            $this->logOnboardingFailure(
                $correlationId,
                $organizationId,
                $actor,
                $stage,
                'unexpected',
                $e,
                [],
                rolledBack: true
            );
            report($e);
            throw EmployeeOnboardingException::validation(
                "Employee creation failed. No new User or Employee record was created. Reference: {$correlationId}",
                ['employee' => ["Employee creation failed. No new User or Employee record was created. Reference: {$correlationId}"]],
                ['correlation_id' => $correlationId, 'rolled_back' => true]
            );
        }
    }

    /**
     * Org-scoped unlinked non-system users eligible for employee linking.
     *
     * @return list<User>
     */
    public function linkableUsers(int $organizationId, ?string $search = null): array
    {
        $linkedIds = Employee::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        $query = User::query()
            ->where('organization_id', $organizationId)
            ->where('is_system_account', false)
            ->whereNotIn('id', $linkedIds !== [] ? $linkedIds : [0])
            ->with('roles')
            ->orderBy('name');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%");
            });
        }

        return $query->limit(100)->get()->all();
    }

    /**
     * @param  list<string>  $roles
     */
    protected function createLoginUser(
        int $organizationId,
        array $data,
        array $roles,
        ?string $password,
        User $actor,
        string $correlationId
    ): User {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw EmployeeOnboardingException::validation(
                'Exact login email is required when creating a new login.',
                ['email' => ['Provide the exact email for the new login. Emails are never auto-renamed.']],
                ['correlation_id' => $correlationId]
            );
        }

        // Preserve exact local-part casing from input while matching case-insensitively.
        $exactEmail = trim((string) ($data['email'] ?? ''));

        if ($roles === []) {
            throw EmployeeOnboardingException::validation(
                'At least one role is required for a new login.',
                ['roles' => ['Select at least one role for the login account.']],
                ['correlation_id' => $correlationId]
            );
        }

        $existingUser = User::withTrashed()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($existingUser) {
            if ((int) $existingUser->organization_id !== $organizationId) {
                throw EmployeeOnboardingException::validation(
                    'This email belongs to another organization and cannot be used.',
                    ['email' => ['Email is not available in this organization.']],
                    ['correlation_id' => $correlationId]
                );
            }

            $linkedEmployee = Employee::query()
                ->where('organization_id', $organizationId)
                ->where('user_id', $existingUser->id)
                ->first();

            if ($linkedEmployee) {
                throw EmployeeOnboardingException::validation(
                    'An employee already exists for this email.',
                    ['email' => ["An employee already exists for this email (code {$linkedEmployee->employee_code})."]],
                    [
                        'action' => 'open_employee',
                        'employee_id' => $linkedEmployee->id,
                        'employee_code' => $linkedEmployee->employee_code,
                        'correlation_id' => $correlationId,
                    ]
                );
            }

            throw EmployeeOnboardingException::validation(
                'A user with this exact email already exists but is not linked to an employee.',
                ['email' => ['Use “Link Existing User” for this email instead of creating a new login. Emails are never auto-suffixed.']],
                [
                    'action' => 'link_existing',
                    'user_id' => $existingUser->id,
                    'user_email' => $existingUser->email,
                    'correlation_id' => $correlationId,
                ]
            );
        }

        // Plain password only — User model casts password to hashed (never Hash::make here).
        $hasPassword = is_string($password) && strlen($password) >= 8;
        $plainPassword = $hasPassword ? $password : Str::password(48);

        $user = User::create([
            'organization_id' => $organizationId,
            'name' => trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: $exactEmail,
            'email' => $exactEmail,
            'password' => $plainPassword,
            'phone' => $data['phone'] ?? null,
            'is_active' => $hasPassword,
            'must_change_password' => true,
            'password_set_at' => $hasPassword ? now() : null,
            'is_system_account' => false,
            'has_financial_access' => $this->financialAccessForRoles($roles),
            'created_by' => $actor->id,
            'creation_source' => 'hr.employee_onboarding',
            'creation_correlation_id' => $correlationId,
        ]);

        $user->syncRoles($roles);

        AuditService::logSensitiveAction(
            event: 'core.user.created_via_employee_onboarding',
            module: 'core',
            model: $user,
            newValues: [
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'must_change_password' => $user->must_change_password,
                'password_set' => $hasPassword,
                'roles' => $roles,
                'creation_source' => 'hr.employee_onboarding',
                'correlation_id' => $correlationId,
                'created_by' => $actor->id,
            ],
            description: "Login {$user->email} created during employee onboarding by {$actor->email}"
        );

        return $user;
    }

    /**
     * Safe failure log — never passwords/tokens.
     *
     * @param  list<string|int>  $validationKeys
     */
    protected function logOnboardingFailure(
        string $correlationId,
        int $organizationId,
        User $actor,
        string $stage,
        string $failedOperation,
        Throwable $e,
        array $validationKeys,
        bool $rolledBack
    ): void {
        Log::warning('hr.employee.onboarding_failed', [
            'correlation_id' => $correlationId,
            'organization_id' => $organizationId,
            'actor_id' => $actor->id,
            'actor_email' => $actor->email,
            'stage' => $stage,
            'failed_operation' => $failedOperation,
            'validation_keys' => $validationKeys,
            'exception_class' => $e::class,
            'exception_message' => $e->getMessage(),
            'rollback_status' => $rolledBack ? 'rolled_back' : 'unknown',
        ]);
    }

    /**
     * @param  list<string>  $roles
     */
    protected function resolveLinkableUser(int $organizationId, ?int $userId, array $roles): User
    {
        if (! $userId) {
            throw EmployeeOnboardingException::validation(
                'Select an existing unlinked user to link.',
                ['user_id' => ['Select a user from the Link Existing User list.']]
            );
        }

        $user = User::query()
            ->where('organization_id', $organizationId)
            ->whereKey($userId)
            ->first();

        if (! $user) {
            throw EmployeeOnboardingException::validation(
                'Selected user was not found in this organization.',
                ['user_id' => ['Selected user is not available in this organization.']]
            );
        }

        if ($user->is_system_account) {
            throw EmployeeOnboardingException::validation(
                'System accounts cannot be linked to employees.',
                ['user_id' => ['System / non-employee accounts cannot be linked to an HR employee.']]
            );
        }

        $alreadyLinked = Employee::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyLinked) {
            throw EmployeeOnboardingException::validation(
                'Selected user is already linked to an employee.',
                ['user_id' => ['This user is already linked to another employee.']]
            );
        }

        if ($roles !== []) {
            $user->syncRoles($roles);
            $user->has_financial_access = $this->financialAccessForRoles($roles);
            $user->save();
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function assertOrgScopedFks(int $organizationId, array $data): void
    {
        if (! empty($data['department_id'])) {
            $ok = Department::query()
                ->where('organization_id', $organizationId)
                ->whereKey($data['department_id'])
                ->exists();
            if (! $ok) {
                throw EmployeeOnboardingException::validation(
                    'Selected department is invalid for this organization.',
                    ['department_id' => ['Select a department from this organization.']]
                );
            }
        }

        if (! empty($data['designation_id'])) {
            $query = Designation::query()
                ->where('organization_id', $organizationId)
                ->whereKey($data['designation_id']);
            if (! empty($data['department_id'])) {
                $query->where('department_id', $data['department_id']);
            }
            if (! $query->exists()) {
                throw EmployeeOnboardingException::validation(
                    'Selected designation is invalid for this organization/department.',
                    ['designation_id' => ['Select a designation that belongs to the chosen department.']]
                );
            }
        }
    }

    protected function assertReportingManager(int $organizationId, mixed $managerId): void
    {
        if ($managerId === null || $managerId === '' || $managerId === 0) {
            return;
        }

        $manager = Employee::query()
            ->where('organization_id', $organizationId)
            ->whereKey((int) $managerId)
            ->first();

        if (! $manager) {
            throw EmployeeOnboardingException::validation(
                'Reporting manager must be an active employee in this organization.',
                ['reporting_manager_id' => ['Selected reporting manager was not found in this organization.']]
            );
        }

        if (! $manager->is_active) {
            throw EmployeeOnboardingException::validation(
                'Reporting manager must be active.',
                ['reporting_manager_id' => ['Selected reporting manager is inactive.']]
            );
        }
    }

    protected function assertUniqueEmployeeCode(int $organizationId, string $code): void
    {
        $exists = Employee::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('employee_code', $code)
            ->exists();

        if ($exists) {
            throw EmployeeOnboardingException::validation(
                'Employee code already exists.',
                ['employee_code' => ['This employee code is already in use. Leave blank to auto-generate.']]
            );
        }
    }

    /**
     * @param  list<mixed>  $roles
     * @return list<string>
     */
    protected function normalizeRoles(array $roles): array
    {
        $normalized = array_values(array_unique(array_filter(array_map('strval', $roles))));

        foreach ($normalized as $role) {
            if ($role === 'super-admin') {
                throw EmployeeOnboardingException::validation(
                    'Cannot assign super-admin via employee onboarding.',
                    ['roles' => ['Super-admin cannot be assigned during employee onboarding.']]
                );
            }
            if (! in_array($role, self::ASSIGNABLE_ROLES, true)) {
                throw EmployeeOnboardingException::validation(
                    "Invalid role: {$role}",
                    ['roles' => ["Invalid role: {$role}"]]
                );
            }
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function financialAccessForRoles(array $roles): bool
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roles)
            ->where('has_financial_access', true)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function onlyFillable(array $data): array
    {
        return array_intersect_key($data, array_flip((new Employee)->getFillable()));
    }

    protected function findIdempotentEmployee(int $organizationId, string $key): ?Employee
    {
        if (! Schema::hasColumn('employees', 'onboarding_idempotency_key')) {
            return null;
        }

        return Employee::query()
            ->where('organization_id', $organizationId)
            ->where('onboarding_idempotency_key', $key)
            ->first();
    }

    /**
     * @param  list<string>  $paths
     */
    protected function cleanupUploadedFiles(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $path) {
            try {
                Storage::disk(HrEmployeeFileService::STORAGE_DISK)->delete($path);
            } catch (Throwable) {
                // best-effort cleanup
            }
        }
    }
}
