<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $manage = Permission::firstOrCreate(
            ['name' => 'inventory.products.manage', 'guard_name' => 'web'],
            ['module' => 'inventory']
        );

        $superAdmin = Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first();
        $director = Role::query()->where('name', 'director')->where('guard_name', 'web')->first();
        $accounts = Role::query()->where('name', 'accounts')->where('guard_name', 'web')->first();
        $procurement = Role::query()->where('name', 'procurement')->where('guard_name', 'web')->first();
        $storeManager = Role::query()->where('name', 'store-manager')->where('guard_name', 'web')->first();

        foreach ([$superAdmin, $director, $accounts] as $role) {
            if ($role && ! $role->hasPermissionTo($manage)) {
                $role->givePermissionTo($manage);
            }
        }

        $inventoryView = Permission::where('name', 'inventory.products.view')->first();
        if ($accounts && $inventoryView && ! $accounts->hasPermissionTo($inventoryView)) {
            $accounts->givePermissionTo($inventoryView);
        }

        foreach ([$procurement, $storeManager] as $role) {
            if (! $role) {
                continue;
            }

            $role->revokePermissionTo([
                'inventory.products.create',
                'inventory.products.update',
                'inventory.products.delete',
                'inventory.products.manage',
            ]);
        }

        $notificationsView = Permission::where('name', 'notifications.notifications.view')->first();
        foreach ([$superAdmin, $director, $accounts] as $role) {
            if ($role && $notificationsView && ! $role->hasPermissionTo($notificationsView)) {
                $role->givePermissionTo($notificationsView);
            }
        }
    }

    public function down(): void
    {
        // Permissions are intentionally left in place on rollback.
    }
};
