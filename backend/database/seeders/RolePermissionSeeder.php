<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    /** @var array<string, array<string>> */
    protected array $modules = [
        'core' => ['users', 'roles', 'settings', 'financial-years', 'audit-logs'],
        'accounting' => [
            'chart-of-accounts',
            'journal-entries',
            'bank-accounts',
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
        'notifications' => ['notifications'],
        'reporting' => ['reports', 'dashboard', 'daily-conveyance'],
    ];

    /** @var array<string, array{financial: bool, description: string}> */
    protected array $roles = [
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

    public function run(): void
    {
        $actions = ['view', 'create', 'update', 'delete', 'approve', 'reject', 'export'];

        foreach ($this->modules as $module => $resources) {
            foreach ($resources as $resource) {
                foreach ($actions as $action) {
                    Permission::firstOrCreate(
                        ['name' => "{$module}.{$resource}.{$action}", 'guard_name' => 'web'],
                        ['module' => $module]
                    );
                }
            }
        }

        Permission::firstOrCreate(
            ['name' => 'inventory.products.manage', 'guard_name' => 'web'],
            ['module' => 'inventory']
        );

        Permission::firstOrCreate(
            ['name' => 'core.users.create-system-account', 'guard_name' => 'web'],
            ['module' => 'core']
        );

        $all = Permission::all();

        $rolePermissions = [
            'super-admin' => $all,
            'director' => Permission::where('name', 'not like', '%.delete')
                ->orWhereIn('name', [
                    'hr.employees.delete',
                    'hr.employee-documents.delete',
                ])
                ->get(),
            'accounts' => Permission::whereIn('module', ['accounting', 'reporting', 'core'])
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
                ->orWhere('name', 'like', 'notifications.%')
                ->get(),
            'sales' => Permission::where(function ($query) {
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
            'procurement' => Permission::where('module', 'procurement')
                ->orWhere(function ($query) {
                    $query->where('module', 'inventory')
                        ->whereNotIn('name', [
                            'inventory.products.create',
                            'inventory.products.update',
                            'inventory.products.delete',
                            'inventory.products.manage',
                        ]);
                })
                ->get(),
            'store-manager' => Permission::where('module', 'inventory')
                ->whereNotIn('name', [
                    'inventory.products.create',
                    'inventory.products.update',
                    'inventory.products.delete',
                    'inventory.products.manage',
                ])
                ->orWhere('name', 'like', 'procurement.purchase-orders.%')
                ->get(),
            'engineer' => Permission::where(function ($query) {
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
            'hr' => Permission::where('module', 'hr')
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
                ])
                ->get(),
            'viewer' => Permission::where('name', 'like', '%.view')->get(),
        ];

        foreach ($this->roles as $roleName => $meta) {
            $role = Role::firstOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                [
                    'has_financial_access' => $meta['financial'],
                    'description' => $meta['description'],
                ]
            );

            $role->syncPermissions($rolePermissions[$roleName] ?? collect());
        }
    }
}
