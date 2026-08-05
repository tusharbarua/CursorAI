<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeService;
use App\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Link an existing login to an HR employee (or create the employee shell).
 * Dry-run by default. Requires --apply --confirm=YES to mutate.
 * Preserves user_id so conveyance/expense reports remain intact.
 * Role changes use syncRoles only (never syncPermissions).
 */
class LinkExistingUserToEmployeeCommand extends Command
{
    protected $signature = 'employees:link-existing-user
                            {--email= : Existing user email (exact match, case-insensitive)}
                            {--name= : Employee full name when creating the employee shell}
                            {--employee-id= : Link to an existing employee id instead of creating}
                            {--role=engineer : Role to assign (default engineer; replaces sales if present)}
                            {--organization= : Organization id (defaults to user org)}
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

        $orgId = (int) ($this->option('organization') ?: $user->organization_id);
        if ((int) $user->organization_id !== $orgId) {
            $this->error('User organization does not match --organization.');

            return self::FAILURE;
        }

        if ($user->is_system_account) {
            $this->error('Refusing to link a system / non-employee account.');

            return self::FAILURE;
        }

        $role = (string) ($this->option('role') ?: 'engineer');
        $existingLink = Employee::query()->where('user_id', $user->id)->first();
        $employeeId = $this->option('employee-id') ? (int) $this->option('employee-id') : null;
        $targetEmployee = $employeeId
            ? Employee::query()->where('organization_id', $orgId)->whereKey($employeeId)->first()
            : $existingLink;

        $name = trim((string) ($this->option('name') ?: $user->name));
        [$first, $last] = $this->splitName($name);

        $currentRoles = $user->roles->pluck('name')->values()->all();
        $nextRoles = array_values(array_unique(array_merge(
            array_diff($currentRoles, ['sales']),
            [$role]
        )));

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
            ['current_roles', implode(', ', $currentRoles) ?: '(none)'],
            ['next_roles', implode(', ', $nextRoles)],
            ['existing_employee', $existingLink ? "{$existingLink->employee_code} (#{$existingLink->id})" : '(none)'],
            ['target_employee', $targetEmployee ? "{$targetEmployee->employee_code} (#{$targetEmployee->id})" : 'CREATE NEW'],
            ['employee_name', "{$first} {$last}"],
            ['conveyance_entries', $conveyanceCount],
            ['expense_entries_created_by', $expenseCount],
        ]);

        if (! $apply) {
            $this->warn('Dry-run only. Re-run with --apply --confirm=YES to persist.');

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
                $employeeService,
                $conveyanceCount,
                $expenseCount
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
                    $targetEmployee->save();
                    $employee = $targetEmployee;
                } else {
                    $code = $employeeService->generateCode($orgId);
                    $employee = Employee::create([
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
                    ]);
                }

                // Role change without destructive permission sync.
                $user->syncRoles($nextRoles);
                $user->employee_code = $employee->employee_code;
                $user->save();

                AuditService::log(
                    event: 'hr.employee.linked_existing_user',
                    module: 'hr',
                    auditable: $employee,
                    newValues: [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'employee_id' => $employee->id,
                        'employee_code' => $employee->employee_code,
                        'roles' => $nextRoles,
                        'conveyance_entries_preserved' => $conveyanceCount,
                        'expense_entries_preserved' => $expenseCount,
                    ],
                    description: "Linked existing user {$user->email} to employee {$employee->employee_code}"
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
