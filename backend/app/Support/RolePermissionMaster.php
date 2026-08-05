<?php

namespace App\Support;

use App\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Production-safe role & permission bootstrap (guard: web).
 */
class RolePermissionMaster
{
    /** @var array<string, array<string>> */
    private static array $modules = [
        'core' => ['users', 'roles', 'settings', 'financial-years', 'audit-logs'],
        'accounting' => [
            'chart-of-accounts',
            'journal-entries',
            'bank-accounts',
            'bank-reconciliations',
            'reports',
            'fiscal-periods',
            'customers',
            'suppliers',
            'invoices',
            'receipts',
            'bills',
            'payments',
            'tax-codes',
            'account-mappings',
            'dashboard',
            'periods',
            'opening-balances',
            'audit',
        ],
        'sales' => ['customers', 'leads', 'quotations', 'proposals', 'sales-orders', 'invoices', 'delivery-challans', 'suppliers'],
        'inventory' => ['warehouses', 'products', 'stock-levels', 'stock-movements', 'stock-transfers'],
        'procurement' => ['purchase-requests', 'rfqs', 'purchase-orders', 'vendor-bills'],
        'projects' => ['projects', 'project-tasks', 'project-milestones', 'net-metering', 'site-visits', 'documents', 'installation-certificates', 'project-expenses'],
        'solar' => ['bom-templates', 'project-boms', 'calculators'],
        'hr' => [
            'employees', 'departments', 'designations', 'shifts', 'attendances',
            'leave-requests', 'leave-types', 'leave-balances', 'payroll-runs', 'payroll-periods',
            'payslips', 'salary-structures', 'appraisal-cycles', 'employee-kpis', 'employee-documents', 'expense-claims',
        ],
        'documents' => ['document-folders', 'documents'],
        'reporting' => ['reports', 'dashboard', 'daily-conveyance'],
        'notifications' => ['notifications'],
    ];

    /** @var array<string, array{financial: bool, description: string}> */
    private static array $roles = [
        'super-admin' => ['financial' => true, 'description' => 'Super Admin'],
        'director' => ['financial' => true, 'description' => 'Director'],
        'accounts' => ['financial' => true, 'description' => 'Accounts'],
        'sales' => ['financial' => false, 'description' => 'Sales'],
        'procurement' => ['financial' => false, 'description' => 'Procurement'],
        'store-manager' => ['financial' => false, 'description' => 'Store Manager'],
        'engineer' => ['financial' => false, 'description' => 'Engineer'],
        'hr' => ['financial' => true, 'description' => 'HR'],
        'viewer' => ['financial' => false, 'description' => 'Viewer'],
    ];

    /**
     * @return array{permissions_created: int, roles_created: int, roles_synced: int}
     */
    public static function ensure(): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $stats = ['permissions_created' => 0, 'roles_created' => 0, 'roles_synced' => 0];

        DB::transaction(function () use (&$stats) {
            $actions = ['view', 'create', 'update', 'delete', 'approve', 'reject', 'export'];

            foreach (self::$modules as $module => $resources) {
                foreach ($resources as $resource) {
                    foreach ($actions as $action) {
                        $permission = Permission::firstOrCreate(
                            ['name' => "{$module}.{$resource}.{$action}", 'guard_name' => 'web'],
                            ['module' => $module]
                        );
                        if ($permission->wasRecentlyCreated) {
                            $stats['permissions_created']++;
                        }
                    }
                }
            }

            Permission::firstOrCreate(
                ['name' => 'inventory.products.manage', 'guard_name' => 'web'],
                ['module' => 'inventory']
            );

            Permission::firstOrCreate(
                ['name' => 'sales.quotation-costing.view', 'guard_name' => 'web'],
                ['module' => 'sales']
            );
            Permission::firstOrCreate(
                ['name' => 'sales.quotation-costing.update', 'guard_name' => 'web'],
                ['module' => 'sales']
            );

            $all = Permission::where('guard_name', 'web')->get();
            $rolePermissions = self::defaultRolePermissions($all);

            foreach (self::$roles as $roleName => $meta) {
                $role = Role::firstOrCreate(
                    ['name' => $roleName, 'guard_name' => 'web'],
                    [
                        'has_financial_access' => $meta['financial'],
                        'description' => $meta['description'],
                    ]
                );

                if ($role->wasRecentlyCreated) {
                    $stats['roles_created']++;
                }

                $role->fill([
                    'has_financial_access' => $meta['financial'],
                    'description' => $meta['description'],
                ])->save();

                $shouldSync = $role->permissions()->count() === 0;

                if ($shouldSync) {
                    $role->syncPermissions($rolePermissions[$roleName] ?? collect());
                    $stats['roles_synced']++;
                }
            }

            // Additive grants for production roles that already have customized permission sets.
            self::ensureExpenseTrackingAdditiveGrants($stats);
            self::ensureDailyConveyanceAdditiveGrants($stats);
            self::ensureAccountingAdditiveGrants($stats);
            self::ensureSystemAccountPermissionAdditiveGrant($stats);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $stats;
    }

    /**
     * Grant Expense Tracking oversight / list permissions without wiping custom role matrices.
     *
     * @param  array{permissions_created: int, roles_created: int, roles_synced: int}  $stats
     */
    private static function ensureExpenseTrackingAdditiveGrants(array &$stats): void
    {
        $grants = [
            'accounts' => [
                'projects.projects.view',
                'projects.project-expenses.view',
                'projects.project-expenses.approve',
                'projects.project-expenses.reject',
                'projects.project-expenses.export',
            ],
            'hr' => [
                'projects.projects.view',
                'projects.project-expenses.view',
                'projects.project-expenses.export',
            ],
            'sales' => [
                'projects.projects.view',
                'projects.projects.create',
                'projects.project-expenses.view',
                'projects.project-expenses.create',
                'projects.project-expenses.update',
                'projects.project-expenses.export',
            ],
            'engineer' => [
                'projects.projects.view',
                'projects.projects.create',
                'projects.project-expenses.view',
                'projects.project-expenses.create',
                'projects.project-expenses.update',
                'projects.project-expenses.export',
            ],
            'director' => [
                'projects.projects.view',
                'projects.project-expenses.view',
                'projects.project-expenses.approve',
                'projects.project-expenses.reject',
                'projects.project-expenses.export',
            ],
            // Production Super Admin roles are rarely empty, so they skip syncPermissions($all).
            // Grant the full expense-tracking set additively so route middleware $user->can() passes.
            'super-admin' => [
                'projects.projects.view',
                'projects.projects.create',
                'projects.project-expenses.view',
                'projects.project-expenses.create',
                'projects.project-expenses.update',
                'projects.project-expenses.delete',
                'projects.project-expenses.approve',
                'projects.project-expenses.reject',
                'projects.project-expenses.export',
            ],
        ];

        self::givePermissionsAdditively($grants, 'projects', $stats);
    }

    /**
     * Grant Daily Conveyance permissions without wiping custom role matrices.
     *
     * @param  array{permissions_created: int, roles_created: int, roles_synced: int}  $stats
     */
    private static function ensureDailyConveyanceAdditiveGrants(array &$stats): void
    {
        $own = [
            'reporting.daily-conveyance.view',
            'reporting.daily-conveyance.create',
            'reporting.daily-conveyance.update',
            'reporting.daily-conveyance.delete',
            'reporting.daily-conveyance.export',
        ];
        $review = [
            ...$own,
            'reporting.daily-conveyance.approve',
            'reporting.daily-conveyance.reject',
        ];

        $grants = [
            'sales' => $own,
            'engineer' => $own,
            'hr' => $review,
            'accounts' => $review,
            'director' => $review,
            // EnforceRoutePermission has no Super Admin bypass — permissions must be assigned.
            'super-admin' => $review,
        ];

        self::givePermissionsAdditively($grants, 'reporting', $stats);
    }

    /**
     * Grant expanded Accounting module permissions without wiping custom matrices.
     *
     * @param  array{permissions_created: int, roles_created: int, roles_synced: int}  $stats
     */
    private static function ensureAccountingAdditiveGrants(array &$stats): void
    {
        $core = [
            'accounting.dashboard.view',
            'accounting.customers.view',
            'accounting.customers.create',
            'accounting.customers.update',
            'accounting.suppliers.view',
            'accounting.suppliers.create',
            'accounting.suppliers.update',
            'accounting.invoices.view',
            'accounting.invoices.create',
            'accounting.invoices.approve',
            'accounting.receipts.view',
            'accounting.receipts.create',
            'accounting.receipts.approve',
            'accounting.bills.view',
            'accounting.bills.create',
            'accounting.bills.approve',
            'accounting.payments.view',
            'accounting.payments.create',
            'accounting.payments.approve',
            'accounting.tax-codes.view',
            'accounting.tax-codes.create',
            'accounting.tax-codes.update',
            'accounting.account-mappings.view',
            'accounting.account-mappings.update',
            'accounting.reports.view',
            'accounting.reports.export',
            'accounting.journal-entries.view',
            'accounting.journal-entries.create',
            'accounting.journal-entries.approve',
            'accounting.chart-of-accounts.view',
            'accounting.bank-accounts.view',
            'accounting.bank-accounts.create',
            'accounting.bank-accounts.update',
            'accounting.bank-reconciliations.reopen',
            'accounting.periods.view',
            'accounting.periods.update',
            'accounting.audit.view',
        ];

        $grants = [
            'accounts' => $core,
            'director' => $core,
            'super-admin' => $core,
            'hr' => [
                'accounting.dashboard.view',
                'accounting.customers.view',
                'accounting.reports.view',
            ],
        ];

        self::givePermissionsAdditively($grants, 'accounting', $stats);
    }

    /**
     * Grant Super Admin permission to create system / non-employee accounts (additive; never sync-wipe).
     *
     * @param  array{permissions_created: int, roles_created: int, roles_synced: int}  $stats
     */
    private static function ensureSystemAccountPermissionAdditiveGrant(array &$stats): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'core.users.create-system-account', 'guard_name' => 'web'],
            ['module' => 'core']
        );
        if ($permission->wasRecentlyCreated) {
            $stats['permissions_created']++;
        }

        $role = Role::where('name', 'super-admin')->where('guard_name', 'web')->first();
        if ($role && ! $role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }
    }

    /**
     * @param  array<string, list<string>>  $grants
     * @param  array{permissions_created: int, roles_created: int, roles_synced: int}  $stats
     */
    private static function givePermissionsAdditively(array $grants, string $module, array &$stats): void
    {
        foreach ($grants as $roleName => $permissionNames) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            foreach ($permissionNames as $permissionName) {
                $permission = Permission::firstOrCreate(
                    ['name' => $permissionName, 'guard_name' => 'web'],
                    ['module' => $module]
                );
                if ($permission->wasRecentlyCreated) {
                    $stats['permissions_created']++;
                }
                if (! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            }
        }
    }

    /** @return array<string, Collection<int, Permission>> */
    private static function defaultRolePermissions($all): array
    {
        return [
            'super-admin' => $all,
            'director' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->where('name', 'not like', '%.delete')
                        ->orWhereIn('name', [
                            'hr.employees.delete',
                            'hr.employee-documents.delete',
                        ]);
                })->get(),
            'accounts' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->whereIn('module', ['accounting', 'reporting', 'core'])
                        ->orWhere('name', 'like', 'sales.invoices.%')
                        ->orWhere('name', 'like', 'sales.suppliers.%')
                        ->orWhere('name', 'like', 'procurement.%')
                        ->orWhereIn('name', [
                            'projects.projects.view',
                            'projects.project-expenses.view',
                            'projects.project-expenses.approve',
                            'projects.project-expenses.reject',
                            'projects.project-expenses.export',
                            'hr.payroll-periods.view',
                            'hr.payroll-periods.export',
                            'hr.payroll-runs.view',
                            'hr.payslips.view',
                            'hr.payslips.export',
                            'hr.salary-structures.view',
                        ])
                        ->orWhere('name', 'inventory.products.view')
                        ->orWhere('name', 'inventory.products.manage')
                        ->orWhere('name', 'like', 'notifications.%');
                })->get(),
            'sales' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->where(function ($inner) {
                        $inner->whereIn('module', ['sales', 'projects'])
                            ->where('name', 'not like', '%.delete')
                            ->where('name', '!=', 'projects.installation-certificates.update');
                    })->orWhereIn('name', [
                        'reporting.daily-conveyance.view',
                        'reporting.daily-conveyance.create',
                        'reporting.daily-conveyance.update',
                        'reporting.daily-conveyance.delete',
                        'reporting.daily-conveyance.export',
                    ]);
                })->get(),
            'procurement' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->where('module', 'procurement')
                        ->orWhere(function ($inner) {
                            $inner->where('module', 'inventory')
                                ->whereNotIn('name', [
                                    'inventory.products.create',
                                    'inventory.products.update',
                                    'inventory.products.delete',
                                    'inventory.products.manage',
                                ]);
                        });
                })->get(),
            'store-manager' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->where('module', 'inventory')
                        ->whereNotIn('name', [
                            'inventory.products.create',
                            'inventory.products.update',
                            'inventory.products.delete',
                            'inventory.products.manage',
                        ])
                        ->orWhere('name', 'like', 'procurement.purchase-orders.%');
                })->get(),
            'engineer' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->where(function ($inner) {
                        $inner->whereIn('module', ['projects', 'solar', 'documents'])
                            ->where('name', 'not like', '%.delete')
                            ->where('name', '!=', 'projects.installation-certificates.update');
                    })->orWhereIn('name', [
                        'reporting.daily-conveyance.view',
                        'reporting.daily-conveyance.create',
                        'reporting.daily-conveyance.update',
                        'reporting.daily-conveyance.delete',
                        'reporting.daily-conveyance.export',
                    ]);
                })->get(),
            'hr' => Permission::where('guard_name', 'web')
                ->where(function ($query) {
                    $query->where('module', 'hr')
                        ->orWhereIn('name', [
                            'projects.projects.view',
                            'projects.project-expenses.view',
                            'projects.project-expenses.export',
                            'reporting.daily-conveyance.view',
                            'reporting.daily-conveyance.create',
                            'reporting.daily-conveyance.update',
                            'reporting.daily-conveyance.delete',
                            'reporting.daily-conveyance.export',
                            'reporting.daily-conveyance.approve',
                            'reporting.daily-conveyance.reject',
                        ]);
                })->get(),
            'viewer' => Permission::where('guard_name', 'web')->where('name', 'like', '%.view')->get(),
        ];
    }
}
