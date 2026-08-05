<?php

namespace App\Modules\Core\Services;

use App\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\UserSession;
use App\Modules\HR\Models\Employee;
use App\Services\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use InvalidArgumentException;

class UserManagementService
{
    /** @var list<string> */
    public const ASSIGNABLE_ROLES = [
        'super-admin',
        'director',
        'accounts',
        'sales',
        'procurement',
        'engineer',
        'store-manager',
        'hr',
        'viewer',
    ];

    public const PERMISSION_CREATE_SYSTEM_ACCOUNT = 'core.users.create-system-account';

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = User::query()
            ->where('organization_id', $organizationId)
            ->with(['roles', 'employee']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%")
                    ->orWhere('designation', 'ilike', "%{$search}%")
                    ->orWhere('department', 'ilike', "%{$search}%");
            });
        }

        if ($role = $filters['role'] ?? null) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    /**
     * Super-Admin-only path for system / non-employee accounts.
     * Employee logins must be created via HR employee onboarding.
     */
    public function createSystemAccount(int $organizationId, array $data, User $actor): User
    {
        $this->ensureSuperAdmin($actor);

        // Require Super Admin role AND explicit permission (additive seed via RolePermissionMaster).
        if (! $actor->hasRole('super-admin') || ! $actor->can(self::PERMISSION_CREATE_SYSTEM_ACCOUNT)) {
            abort(403, 'Super Admin with core.users.create-system-account permission is required to create system accounts.');
        }

        $reason = trim((string) ($data['system_account_reason'] ?? ''));
        if (strlen($reason) < 8) {
            throw new InvalidArgumentException('A reason (at least 8 characters) is required when creating a system / non-employee account.');
        }

        $email = trim((string) ($data['email'] ?? ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Exact email is required. Emails are never auto-renamed or numbered.');
        }

        if (User::withTrashed()->whereRaw('LOWER(email) = ?', [strtolower($email)])->exists()) {
            throw new InvalidArgumentException('A user with this exact email already exists. Emails are never auto-suffixed.');
        }

        $roles = $this->normalizeRoles($data['roles'] ?? []);
        $this->assertRoleAssignmentAllowed($actor, $roles);

        // Plain password only — User model casts password to hashed (never Hash::make / never log plaintext).
        $hasPassword = isset($data['password']) && is_string($data['password']) && strlen($data['password']) >= 8;
        $plainPassword = $hasPassword ? $data['password'] : Str::password(48);
        $correlationId = (string) Str::uuid();

        $user = User::create([
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'email' => $email,
            'password' => $plainPassword,
            'phone' => $data['phone'] ?? null,
            'designation' => $data['designation'] ?? null,
            'department' => $data['department'] ?? null,
            'employee_code' => $data['employee_code'] ?? null,
            'has_financial_access' => $data['has_financial_access'] ?? $this->financialAccessForRoles($roles),
            'is_active' => $hasPassword ? ($data['is_active'] ?? true) : false,
            'is_system_account' => true,
            'system_account_reason' => $reason,
            'must_change_password' => true,
            'password_set_at' => $hasPassword ? now() : null,
            'created_by' => $actor->id,
            'creation_source' => 'core.system_account',
            'creation_correlation_id' => $correlationId,
        ]);

        $user->syncRoles($roles);

        AuditService::logSensitiveAction(
            event: 'core.user.system_account_created',
            module: 'core',
            model: $user,
            newValues: array_merge($this->auditSnapshot($user->fresh('roles')), [
                'system_account_reason' => $reason,
                'password_set' => $hasPassword,
                'creation_source' => 'core.system_account',
                'correlation_id' => $correlationId,
                'created_by' => $actor->id,
            ]),
            description: "System account {$user->email} created by {$actor->email}: {$reason}"
        );

        return $user->fresh(['roles', 'employee']);
    }

    /**
     * @deprecated Employee logins must be created via HR. Kept only for internal/test callers that explicitly opt in.
     */
    public function create(int $organizationId, array $data, User $actor): User
    {
        return $this->createSystemAccount($organizationId, array_merge($data, [
            'system_account_reason' => $data['system_account_reason'] ?? 'Legacy create path',
            'is_system_account' => true,
        ]), $actor);
    }

    public function update(User $user, array $data, User $actor): User
    {
        $this->assertCanManageTarget($actor, $user);

        $roles = isset($data['roles']) ? $this->normalizeRoles($data['roles']) : null;
        if ($roles !== null) {
            $this->assertRoleAssignmentAllowed($actor, $roles, $user);
        }

        $payload = [];
        foreach (['name', 'phone', 'designation', 'department', 'employee_code', 'is_active', 'has_financial_access'] as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = $data[$key];
            }
        }

        if ($roles !== null && ! array_key_exists('has_financial_access', $payload)) {
            $payload['has_financial_access'] = $this->financialAccessForRoles($roles);
        }

        $before = $this->auditSnapshot($user->load(['roles', 'employee']));
        $user->update($payload);

        if ($roles !== null) {
            $user->syncRoles($roles);
        }

        $after = $this->auditSnapshot($user->fresh(['roles', 'employee']));

        AuditService::logSensitiveAction(
            event: 'core.user.updated',
            module: 'core',
            model: $user,
            oldValues: $before,
            newValues: $after,
            description: "User {$user->email} updated by {$actor->email}"
        );

        return $user->fresh(['roles', 'employee']);
    }

    public function deactivate(User $user, User $actor): User
    {
        if ($user->id === $actor->id) {
            throw new InvalidArgumentException('You cannot deactivate your own account.');
        }

        $this->assertCanManageTarget($actor, $user);

        $before = $this->auditSnapshot($user->load(['roles', 'employee']));
        $user->update(['is_active' => false]);
        $this->revokeSessions($user);

        AuditService::logSensitiveAction(
            event: 'core.user.deactivated',
            module: 'core',
            model: $user,
            oldValues: $before,
            newValues: $this->auditSnapshot($user->fresh(['roles', 'employee'])),
            description: "User {$user->email} deactivated by {$actor->email}"
        );

        return $user->fresh(['roles', 'employee']);
    }

    public function reactivate(User $user, User $actor): User
    {
        $this->assertCanManageTarget($actor, $user);

        if (! $user->password_set_at && ! $user->is_system_account) {
            // Allow reactivate but keep must_change_password if never set via admin reset.
        }

        $before = $this->auditSnapshot($user->load(['roles', 'employee']));
        $user->update(['is_active' => true]);

        AuditService::logSensitiveAction(
            event: 'core.user.reactivated',
            module: 'core',
            model: $user,
            oldValues: $before,
            newValues: $this->auditSnapshot($user->fresh(['roles', 'employee'])),
            description: "User {$user->email} reactivated by {$actor->email}"
        );

        return $user->fresh(['roles', 'employee']);
    }

    public function resetPassword(User $user, string $password, User $actor): void
    {
        $this->assertCanManageTarget($actor, $user);

        $user->password = $password;
        $user->must_change_password = true;
        $user->password_set_at = now();
        if (! $user->is_active) {
            $user->is_active = true;
        }
        $user->save();
        $this->revokeSessions($user);
        $user->tokens()->delete();

        AuditService::logSensitiveAction(
            event: 'core.user.password_reset',
            module: 'core',
            model: $user,
            newValues: [
                'email' => $user->email,
                'must_change_password' => true,
                'password_set' => true,
            ],
            description: "Password reset for {$user->email} by {$actor->email}"
        );
    }

    public function ensureSuperAdmin(User $actor): void
    {
        if (! $actor->hasRole('super-admin')) {
            abort(403, 'Only super administrators can manage users.');
        }
    }

    public function linkedEmployeeSummary(User $user): ?array
    {
        $employee = $user->relationLoaded('employee')
            ? $user->employee
            : Employee::query()->where('user_id', $user->id)->first();

        if (! $employee) {
            return null;
        }

        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'full_name' => $employee->full_name,
            'is_active' => $employee->is_active,
        ];
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    protected function normalizeRoles(array $roles): array
    {
        $normalized = array_values(array_unique(array_filter(array_map('strval', $roles))));

        foreach ($normalized as $role) {
            if (! in_array($role, self::ASSIGNABLE_ROLES, true)) {
                throw new InvalidArgumentException("Invalid role: {$role}");
            }
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('At least one role is required.');
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function assertRoleAssignmentAllowed(User $actor, array $roles, ?User $target = null): void
    {
        if (in_array('super-admin', $roles, true) && ! $actor->hasRole('super-admin')) {
            throw new InvalidArgumentException('Only super administrators can assign the super-admin role.');
        }

        if ($target && $target->hasRole('super-admin') && ! $actor->hasRole('super-admin')) {
            throw new InvalidArgumentException('Only super administrators can modify super-admin accounts.');
        }
    }

    protected function assertCanManageTarget(User $actor, User $target): void
    {
        if ($target->organization_id !== $actor->organization_id) {
            abort(404);
        }

        if ($target->hasRole('super-admin') && ! $actor->hasRole('super-admin')) {
            throw new InvalidArgumentException('Only super administrators can modify super-admin accounts.');
        }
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

    protected function revokeSessions(User $user): void
    {
        UserSession::query()
            ->where('user_id', $user->id)
            ->update(['is_active' => false]);
    }

    protected function auditSnapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'designation' => $user->designation,
            'department' => $user->department,
            'is_active' => $user->is_active,
            'has_financial_access' => $user->has_financial_access,
            'is_system_account' => (bool) $user->is_system_account,
            'must_change_password' => (bool) $user->must_change_password,
            'linked_employee_id' => $user->employee?->id,
            'roles' => $user->roles->pluck('name')->values()->all(),
        ];
    }
}
