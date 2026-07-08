<?php

namespace Tests\Concerns;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

trait InteractsWithApi
{
    protected function seedPermissions(): Organization
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RolePermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
    }

    protected function actingAsAdmin(?Organization $org = null): User
    {
        $org ??= $this->seedPermissions();
        app()->instance('current_organization_id', $org->id);

        $user = User::create([
            'organization_id' => $org->id,
            'name' => 'Admin User',
            'email' => 'admin-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
            'has_financial_access' => true,
        ]);

        $user->assignRole('super-admin');
        Sanctum::actingAs($user);

        return $user;
    }

    protected function actingAsRole(string $role, ?Organization $org = null, bool $financial = false): User
    {
        $org ??= $this->seedPermissions();
        app()->instance('current_organization_id', $org->id);

        $user = User::create([
            'organization_id' => $org->id,
            'name' => ucfirst($role).' User',
            'email' => $role.'-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
            'has_financial_access' => $financial,
        ]);

        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }
}
