<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeService;
use App\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Link an existing login to an HR employee (or create the employee shell).
 * Dry-run by default. Requires --apply --confirm=YES to mutate.
 * Preserves user_id so conveyance/expense reports remain intact.
 * Role changes use syncRoles only (never syncPermissions) — direct custom permissions are preserved.
 *
 * Role policy:
 * - single-primary (default): assign --role (default engineer) and remove sales.
 * - additive: assign --role and keep existing roles including sales.
 */
class LinkExistingUserToEmployeeCommand extends Command
{
    protected $signature = 'employees:link-existing-user
                            {--email= : Existing user email (exact match, case-insensitive)}
                            {--name= : Employee full name when creating the employee shell}
                            {--employee-id= : Link to an existing employee id instead of creating}
                            {--department= : Department name (resolved in user org)}
                            {--designation= : Designation name (resolved in user org / department)}
                            {--dob= : Date of birth (YYYY-MM-DD)}
                            {--joining-date= : Joining / join date (YYYY-MM-DD)}
                            {--role=engineer : Role to assign (default engineer)}
                            {--role-policy=single-primary : single-primary (remove sales) or additive (keep other roles)}
                            {--organization= : Organization id (defaults to user org; must match user org)}
                            {--apply : Persist changes (default is dry-run)}
                            {--confirm= : Must be YES with --apply}';

    protected $description = 'Link an existing user to an employee (dry-run default; preserves reports)';

    public function handle(EmployeeService $employeeService): int
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('employees')) {
            $this->error('users/employees tables missing.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->option('email')));
        if ($email === '') {
            $this->error('--email is required.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $confirm = (string) $this->option('confirm');

        if ($apply && $confirm !== 'YES') {
            $this->error('Refusing to apply without --confirm=YES');

            return self::FAILURE;
        }

        $user = User::withTrashed()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->with('roles')
            ->first();

        if (! $user) {
            $this->error("User not found for email: {$email}");

            return self::FAILURE;
        }

        $orgOption = $this->option('organization');
        $orgId = $orgOption !== null && $orgOption !== ''
            ? (int) $orgOption
            : (int) $user->organization_id;

        if ((int) $user->organization_id !== $orgId) {
            $this->error(sprintf(
                'Organization mismatch: user.organization_id=%d but --organization=%d. Refusing to proceed (org is never silently overridden).',
                $user->organization_id,
                $orgId
            ));

            return self::FAILURE;
        }

        if ($user->is_system_account) {
            $this->error('Refusing to link a system / non-employee account.');

            return self::FAILURE;
        }

        $role = (string) ($this->option('role') ?: 'engineer');
        $rolePolicy = strtolower((string) ($this->option('role-policy') ?: 'single-primary'));
        if (! in_array($rolePolicy, ['single-primary', 'additive'], true)) {
            $this->error('--role-policy must be single-primary or additive.');

            return self::FAILURE;
        }

        $existingLink = Employee::query()->where('user_id', $user->id)->first();
        $employeeId = $this->option('employee-id') ? (int) $this->option('employee-id') : null;
        $targetEmployee = $employeeId
            ? Employee::query()->where('organization_id', $orgId)->whereKey($employeeId)->first()
            : $existingLink;

        if ($employeeId && ! $targetEmployee) {
            $this->error("Employee #{$employeeId} not found in organization {$orgId}.");

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $user->name));
        [$first, $last] = $this->splitName($name);

        $departmentName = trim((string) $this->option('department'));
        $designationName = trim((string) $this->option('designation'));
        $dob = trim((string) $this->option('dob'));
        $joiningDate = trim((string) $this->option('joining-date'));

        $department = null;
        $designation = null;

        if ($departmentName !== '') {
            $department = Department::query()
                ->where('organization_id', $orgId)
                ->whereRaw('LOWER(name) = ?', [strtolower($departmentName)])
                ->first();
            if (! $department) {
                $this->error("Department \"{$departmentName}\" not found in organization {$orgId}.");

                return self::FAILURE;
            }
        }

        if ($designationName !== '') {
            $designationQuery = Designation::query()
                ->where('organization_id', $orgId)
                ->whereRaw('LOWER(name) = ?', [strtolower($designationName)]);
            if ($department) {
                $designationQuery->where('department_id', $department->id);
            }
            $designation = $designationQuery->first();
            if (! $designation) {
                $this->error("Designation \"{$designationName}\" not found in organization {$orgId}"
                    .($department ? " / department {$department->name}" : '').'.');

                return self::FAILURE;
            }
        }

        foreach (['dob' => $dob, 'joining-date' => $joiningDate] as $label => $value) {
            if ($value !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $this->error("--{$label} must be YYYY-MM-DD.");

                return self::FAILURE;
            }
        }

        $currentRoles = $user->roles->pluck('name')->values()->all();
        $nextRoles = $rolePolicy === 'additive'
            ? array_values(array_unique(array_merge($currentRoles, [$role])))
            : array_values(array_unique(array_merge(
                array_diff($currentRoles, ['sales']),
                [$role]
            )));

        $directPermissionNames = $user->getDirectPermissions()->pluck('name')->sort()->values()->all();

        $conveyanceCount = Schema::hasTable('daily_conveyance_entries')
            ? (int) DB::table('daily_conveyance_entries')->where('user_id', $user->id)->count()
            : 0;
        $expenseCount = Schema::hasTable('project_expense_entries')
            ? (int) DB::table('project_expense_entries')->where('created_by', $user->id)->count()
            : 0;

        $this->info($apply ? 'APPLY MODE' : 'DRY-RUN (no changes)');
        $this->table(['Field', 'Value'], [
            ['user_id', $user->id],
            ['email', $user->email],
            ['organization_id', $orgId],
            ['organization_source', $orgOption !== null && $orgOption !== '' ? '--organization' : 'user.organization_id (default)'],
            ['name', "{$first} {$last}"],
            ['department', $department ? "{$department->name} (#{$department->id})" : ($departmentName !== '' ? $departmentName : '(not provided)')],
            ['designation', $designation ? "{$designation->name} (#{$designation->id})" : ($designationName !== '' ? $designationName : '(not provided)')],
            ['dob', $dob !== '' ? $dob : '(not provided)'],
            ['joining_date', $joiningDate !== '' ? $joiningDate : '(not provided)'],
            ['role', $role],
            ['role_policy', $rolePolicy],
            ['current_roles', implode(', ', $currentRoles) ?: '(none)'],
            ['next_roles', implode(', ', $nextRoles)],
            ['direct_custom_permissions', implode(', ', $directPermissionNames) ?: '(none — will be preserved)'],
            ['existing_employee', $existingLink ? "{$existingLink->employee_code} (#{$existingLink->id})" : '(none)'],
            ['target_employee', $targetEmployee ? "{$targetEmployee->employee_code} (#{$targetEmployee->id})" : 'CREATE NEW'],
            ['conveyance_entries', $conveyanceCount],
            ['expense_entries_created_by', $expenseCount],
        ]);

        if (! $apply) {
            $this->warn('Dry-run only. Re-run with --apply --confirm=YES to persist.');
            $this->line('Example Abry dry-run:');
            $this->line('  php artisan employees:link-existing-user --email=project.ctg@alektraepc.com --name="Abry Boksh" --department=Engineering --designation="Jnr Engineer" --dob=2000-12-20 --joining-date=2026-01-05 --role=engineer --role-policy=single-primary');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use (
                $user,
                $orgId,
                $targetEmployee,
                $existingLink,
                $first,
                $last,
                $nextRoles,
                $currentRoles,
                $role,
                $rolePolicy,
                $employeeService,
                $conveyanceCount,
                $expenseCount,
                $department,
                $designation,
                $dob,
                $joiningDate,
                $directPermissionNames
            ) {
                DB::selectOne('SELECT pg_advisory_xact_lock(?)', [$orgId]);

                if ($existingLink && $targetEmployee && $existingLink->id !== $targetEmployee->id) {
                    throw new \RuntimeException('User is already linked to a different employee.');
                }

                if ($targetEmployee) {
                    if ($targetEmployee->user_id && (int) $targetEmployee->user_id !== (int) $user->id) {
                        throw new \RuntimeException('Target employee is already linked to another user.');
                    }
                    $targetEmployee->user_id = $user->id;
                    if (empty($targetEmployee->email)) {
                        $targetEmployee->email = $user->email;
                    }
                    if ($department) {
                        $targetEmployee->department_id = $department->id;
                    }
                    if ($designation) {
                        $targetEmployee->designation_id = $designation->id;
                    }
                    if ($dob !== '' && Schema::hasColumn('employees', 'date_of_birth')) {
                        $targetEmployee->date_of_birth = $dob;
                    }
                    if ($joiningDate !== '') {
                        if (Schema::hasColumn('employees', 'join_date')) {
                            $targetEmployee->join_date = $joiningDate;
                        } elseif (Schema::hasColumn('employees', 'joining_date')) {
                            $targetEmployee->joining_date = $joiningDate;
                        }
                    }
                    $targetEmployee->save();
                    $employee = $targetEmployee;
                } else {
                    $code = $employeeService->generateCode($orgId);
                    $payload = [
                        'organization_id' => $orgId,
                        'user_id' => $user->id,
                        'employee_code' => $code,
                        'first_name' => $first,
                        'last_name' => $last !== '' ? $last : null,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'employment_type' => 'permanent',
                        'employment_status' => 'active',
                        'is_active' => true,
                    ];
                    if ($department) {
                        $payload['department_id'] = $department->id;
                    }
                    if ($designation) {
                        $payload['designation_id'] = $designation->id;
                    }
                    if ($dob !== '' && Schema::hasColumn('employees', 'date_of_birth')) {
                        $payload['date_of_birth'] = $dob;
                    }
                    if ($joiningDate !== '') {
                        if (Schema::hasColumn('employees', 'join_date')) {
                            $payload['join_date'] = $joiningDate;
                        } elseif (Schema::hasColumn('employees', 'joining_date')) {
                            $payload['joining_date'] = $joiningDate;
                        }
                    }
                    $employee = Employee::create($payload);
                }

                // Role change without destructive permission sync — preserves direct custom permissions.
                $user->syncRoles($nextRoles);
                $user->employee_code = $employee->employee_code;
                $user->save();

                $preservedDirect = $user->fresh()->getDirectPermissions()->pluck('name')->sort()->values()->all();
                if ($preservedDirect !== $directPermissionNames) {
                    // Restore any direct permissions that syncRoles should not have touched (defensive).
                    foreach ($directPermissionNames as $permissionName) {
                        $permission = Permission::findByName($permissionName, 'web');
                        if ($permission && ! $user->hasDirectPermission($permission)) {
                            $user->givePermissionTo($permission);
                        }
                    }
                }

                $afterConveyance = Schema::hasTable('daily_conveyance_entries')
                    ? (int) DB::table('daily_conveyance_entries')->where('user_id', $user->id)->count()
                    : 0;
                $afterExpense = Schema::hasTable('project_expense_entries')
                    ? (int) DB::table('project_expense_entries')->where('created_by', $user->id)->count()
                    : 0;

                if ($afterConveyance !== $conveyanceCount || $afterExpense !== $expenseCount) {
                    throw new \RuntimeException('Report row counts changed unexpectedly; aborting.');
                }

                AuditService::log(
                    event: 'hr.employee.linked_existing_user',
                    module: 'hr',
                    auditable: $employee,
                    newValues: [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'employee_id' => $employee->id,
                        'employee_code' => $employee->employee_code,
                        'previous_roles' => $currentRoles,
                        'roles' => $nextRoles,
                        'role_policy' => $rolePolicy,
                        'assigned_role' => $role,
                        'direct_permissions_preserved' => $directPermissionNames,
                        'conveyance_entries_preserved' => $conveyanceCount,
                        'expense_entries_preserved' => $expenseCount,
                        'department_id' => $employee->department_id,
                        'designation_id' => $employee->designation_id,
                        'dob' => $dob !== '' ? $dob : null,
                        'joining_date' => $joiningDate !== '' ? $joiningDate : null,
                    ],
                    description: "Linked existing user {$user->email} to employee {$employee->employee_code}; role policy {$rolePolicy}"
                );

                $this->info("Linked user #{$user->id} → employee {$employee->employee_code} (#{$employee->id})");
            });
        } catch (\Throwable $e) {
            $this->error('Link failed: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'Employee';
        $last = trim(implode(' ', array_slice($parts, 1)));

        return [$first, $last];
    }
}
