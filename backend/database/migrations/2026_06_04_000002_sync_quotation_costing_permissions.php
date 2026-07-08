<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $view = Permission::firstOrCreate(
            ['name' => 'sales.quotation-costing.view', 'guard_name' => 'web'],
            ['module' => 'sales']
        );

        $update = Permission::firstOrCreate(
            ['name' => 'sales.quotation-costing.update', 'guard_name' => 'web'],
            ['module' => 'sales']
        );

        foreach (['super-admin', 'director'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            if (! $role->hasPermissionTo($view)) {
                $role->givePermissionTo($view);
            }

            if (! $role->hasPermissionTo($update)) {
                $role->givePermissionTo($update);
            }
        }
    }

    public function down(): void
    {
        // Permissions retained on rollback.
    }
};
