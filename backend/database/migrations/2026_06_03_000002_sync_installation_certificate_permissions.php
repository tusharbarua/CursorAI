<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $actions = ['view', 'create', 'update', 'delete'];
        foreach ($actions as $action) {
            Permission::firstOrCreate(
                ['name' => "projects.installation-certificates.{$action}", 'guard_name' => 'web'],
                ['module' => 'projects']
            );
        }

        $view = Permission::findByName('projects.installation-certificates.view', 'web');
        $create = Permission::findByName('projects.installation-certificates.create', 'web');
        $update = Permission::findByName('projects.installation-certificates.update', 'web');
        $delete = Permission::findByName('projects.installation-certificates.delete', 'web');

        $allRoles = Role::where('guard_name', 'web')->get();
        foreach ($allRoles as $role) {
            if (! $role->hasPermissionTo($view)) {
                $role->givePermissionTo($view);
            }
        }

        foreach (['super-admin', 'director', 'sales', 'engineer'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($create)) {
                $role->givePermissionTo($create);
            }
        }

        foreach (['super-admin', 'director'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($update)) {
                $role->givePermissionTo($update);
            }
        }

        $superAdmin = Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first();
        if ($superAdmin && ! $superAdmin->hasPermissionTo($delete)) {
            $superAdmin->givePermissionTo($delete);
        }

        foreach (['sales', 'engineer', 'procurement', 'store-manager', 'accounts', 'hr', 'viewer', 'director'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && $role->hasPermissionTo($delete)) {
                $role->revokePermissionTo($delete);
            }
        }

        foreach (['sales', 'engineer'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && $role->hasPermissionTo($update)) {
                $role->revokePermissionTo($update);
            }
        }
    }

    public function down(): void
    {
        // Permissions retained on rollback.
    }
};
