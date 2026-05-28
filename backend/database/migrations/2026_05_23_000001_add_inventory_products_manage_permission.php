<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'inventory.products.manage', 'guard_name' => 'web'],
            ['module' => 'inventory']
        );

        $admin = Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first();
        if ($admin && ! $admin->hasPermissionTo($permission)) {
            $admin->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::query()
            ->where('name', 'inventory.products.manage')
            ->where('guard_name', 'web')
            ->delete();
    }
};
