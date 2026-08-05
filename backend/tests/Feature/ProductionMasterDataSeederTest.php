<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Modules\Sales\Models\QuotationTerm;
use Database\Seeders\ProductionMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionMasterDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_seeder_is_idempotent_and_keeps_existing_customized_template(): void
    {
        $organization = Organization::query()->create([
            'name' => 'Prod Org',
            'slug' => 'prod-org',
            'currency' => 'BDT',
            'country' => 'BD',
        ]);

        QuotationTemplate::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Custom Template',
            'is_default' => true,
            'is_active' => true,
            'header_title' => 'Customized Header',
            'styling' => ['cover_image_path' => 'custom/cover.png'],
        ]);

        $this->seed(ProductionMasterDataSeeder::class);
        $this->seed(ProductionMasterDataSeeder::class);

        $this->assertDatabaseHas('quotation_templates', [
            'organization_id' => $organization->id,
            'name' => 'Custom Template',
            'header_title' => 'Customized Header',
        ]);
        $this->assertSame(1, QuotationTemplate::query()->where('organization_id', $organization->id)->where('is_default', true)->count());
        $this->assertGreaterThanOrEqual(1, QuotationTerm::query()->where('organization_id', $organization->id)->count());
        $this->assertDatabaseHas('products', [
            'organization_id' => $organization->id,
            'sku' => 'ITC-SVC-PERWATT',
        ]);
    }

    public function test_master_seeder_creates_required_roles_and_permissions_on_web_guard(): void
    {
        Organization::query()->create([
            'name' => 'Role Org',
            'slug' => 'role-org',
            'currency' => 'BDT',
            'country' => 'BD',
        ]);

        $this->seed(ProductionMasterDataSeeder::class);

        foreach (['super-admin', 'director', 'accounts', 'sales', 'procurement', 'store-manager', 'engineer', 'hr', 'viewer'] as $roleName) {
            $this->assertDatabaseHas('roles', [
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        $this->assertDatabaseHas('permissions', [
            'name' => 'core.users.view',
            'guard_name' => 'web',
        ]);
        $this->assertDatabaseHas('permissions', [
            'name' => 'sales.quotations.update',
            'guard_name' => 'web',
        ]);
        $this->assertDatabaseHas('permissions', [
            'name' => 'core.users.create-system-account',
            'guard_name' => 'web',
        ]);

        $superAdmin = Role::findByName('super-admin', 'web');
        $this->assertTrue($superAdmin->hasPermissionTo('core.users.create-system-account'));
    }

    public function test_master_seeder_is_additive_and_does_not_wipe_custom_role_permissions(): void
    {
        Organization::query()->create([
            'name' => 'Custom Perm Org',
            'slug' => 'custom-perm-org',
            'currency' => 'BDT',
            'country' => 'BD',
        ]);

        $this->seed(ProductionMasterDataSeeder::class);

        $role = Role::findByName('super-admin', 'web');
        $kept = \Spatie\Permission\Models\Permission::findByName('hr.employees.view', 'web');
        $role->syncPermissions([$kept]);

        $this->seed(ProductionMasterDataSeeder::class);

        $role->refresh();
        $names = $role->permissions()->pluck('name')->all();
        $this->assertContains('hr.employees.view', $names);
        $this->assertContains('core.users.create-system-account', $names);
        $this->assertLessThan(
            \Spatie\Permission\Models\Permission::where('guard_name', 'web')->count(),
            count($names),
            'Customized super-admin must not be force-synced to the full permission set'
        );
    }

    public function test_sales_role_can_be_assigned_during_user_creation(): void
    {
        $organization = Organization::query()->create([
            'name' => 'User Org',
            'slug' => 'user-org',
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
        $this->seed(ProductionMasterDataSeeder::class);

        $admin = User::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $admin->assignRole('super-admin');

        $response = $this->actingAs($admin)->postJson('/api/v1/core/users', [
            'name' => 'Integration Bot',
            'email' => 'integration-bot@example.com',
            'password' => 'password123',
            'roles' => ['viewer'],
            'is_system_account' => true,
            'system_account_reason' => 'Automated integration account for ERP sync',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => Role::findByName('viewer', 'web')->id,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'integration-bot@example.com',
            'is_system_account' => true,
        ]);
    }
}
