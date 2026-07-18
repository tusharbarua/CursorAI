<?php

namespace Tests\Feature;

use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Modules\Core\Models\Organization;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use App\Support\RolePermissionMaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class DailyConveyanceSuperAdminPermissionTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    /** @var list<string> */
    private const CONVEYANCE_PERMISSIONS = [
        'reporting.daily-conveyance.view',
        'reporting.daily-conveyance.create',
        'reporting.daily-conveyance.update',
        'reporting.daily-conveyance.delete',
        'reporting.daily-conveyance.export',
        'reporting.daily-conveyance.approve',
        'reporting.daily-conveyance.reject',
    ];

    public function test_master_seeder_grants_daily_conveyance_to_existing_super_admin_additively(): void
    {
        $custom = Permission::firstOrCreate(
            ['name' => 'core.users.view', 'guard_name' => 'web'],
            ['module' => 'core']
        );

        $role = Role::firstOrCreate(
            ['name' => 'super-admin', 'guard_name' => 'web'],
            ['has_financial_access' => true, 'description' => 'Super Admin']
        );
        // Simulate production: role already customized, so ensure() will not syncPermissions($all).
        $role->syncPermissions([$custom]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::CONVEYANCE_PERMISSIONS as $name) {
            $this->assertFalse(
                $role->permissions()->where('name', $name)->exists(),
                "super-admin should not yet have {$name}"
            );
        }

        RolePermissionMaster::ensure();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role->refresh();

        foreach (self::CONVEYANCE_PERMISSIONS as $name) {
            $this->assertTrue(
                $role->hasPermissionTo($name),
                "super-admin should receive {$name} additively"
            );
        }
        $this->assertTrue($role->hasPermissionTo('core.users.view'), 'Custom permission must be preserved');

        $countAfterFirst = $role->permissions()->count();
        RolePermissionMaster::ensure();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role->refresh();

        $this->assertSame(
            $countAfterFirst,
            $role->permissions()->count(),
            'Re-running the seeder must not duplicate role permissions'
        );
        $this->assertTrue($role->hasPermissionTo('core.users.view'));
    }

    public function test_super_admin_auth_payload_includes_daily_conveyance_permissions(): void
    {
        $org = $this->seedProductionLikeSuperAdmin();

        $admin = $this->actingAsRole('super-admin', $org, true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin->load('roles', 'permissions');

        $payload = (new UserResource($admin))->toArray(Request::create('/api/v1/auth/me', 'GET'));
        $permissions = collect($payload['permissions'] ?? [])->all();

        foreach (self::CONVEYANCE_PERMISSIONS as $name) {
            $this->assertContains($name, $permissions, "auth payload missing {$name}");
        }
    }

    public function test_super_admin_can_access_dashboard_view_other_employee_export_and_workflow(): void
    {
        $org = $this->seedProductionLikeSuperAdmin();
        $sales = $this->actingAsRole('sales', $org);

        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-03-12',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '10:00',
                'transport_means' => 'uber',
                'amount' => 350,
            ]],
        ])->assertCreated();

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 3,
        ])->assertOk();

        $report = DailyConveyanceMonthlyReport::query()->where('user_id', $sales->id)->firstOrFail();
        $admin = $this->actingAsRole('super-admin', $org, true);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3&user_id='.$sales->id)
            ->assertOk()
            ->assertJsonPath('data.can_view_all', true)
            ->assertJsonPath('data.can_approve', true)
            ->assertJsonPath('data.can_reject', true)
            ->assertJsonPath('data.monthly_total', 350);

        $this->get('/api/v1/reporting/daily-conveyance/pdf?year=2026&month=3&user_id='.$sales->id)
            ->assertOk();

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3&user_id='.$sales->id)
            ->assertOk()
            ->assertJsonPath('data.can_lock', true);

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/lock')
            ->assertOk()
            ->assertJsonPath('data.status', 'locked');

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/unlock')
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        // Rebuild a submitted report to cover reject.
        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);
        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 3,
        ])->assertOk();
        $report->refresh();

        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/reject', [
            'reason' => 'Incomplete trip details',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_lock_and_unlock_routes_require_approve_permission(): void
    {
        RolePermissionMaster::ensure();

        $overrides = config('route_permissions.overrides');
        $this->assertSame('reporting.daily-conveyance.approve', $overrides['reporting.daily-conveyance.lock']);
        $this->assertSame('reporting.daily-conveyance.approve', $overrides['reporting.daily-conveyance.unlock']);
        $this->assertNull(
            Permission::query()->where('name', 'reporting.daily-conveyance.lock')->first(),
            'No dedicated lock permission should exist'
        );
        $this->assertNull(
            Permission::query()->where('name', 'reporting.daily-conveyance.unlock')->first(),
            'No dedicated unlock permission should exist'
        );
    }

    /**
     * Mirror production: Super Admin already has permissions, so RolePermissionMaster
     * must grant Daily Conveyance additively rather than via a full sync.
     */
    protected function seedProductionLikeSuperAdmin()
    {
        // First pass creates roles/permissions. Empty roles receive a full default sync.
        RolePermissionMaster::ensure();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = Role::findByName('super-admin', 'web');
        $this->assertNotNull($role);

        // Strip conveyance (and keep a non-empty customized set) to match production.
        $kept = Permission::query()
            ->where('guard_name', 'web')
            ->where('name', 'like', 'core.%')
            ->get();
        $role->syncPermissions($kept);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::CONVEYANCE_PERMISSIONS as $name) {
            $this->assertFalse($role->fresh()->hasPermissionTo($name));
        }

        // Second pass must restore Daily Conveyance additively without wiping core.*.
        RolePermissionMaster::ensure();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role->refresh();

        foreach (self::CONVEYANCE_PERMISSIONS as $name) {
            $this->assertTrue($role->hasPermissionTo($name));
        }
        $this->assertTrue($role->hasPermissionTo('core.users.view'));

        return Organization::create([
            'name' => 'Prod-like Org',
            'slug' => 'prod-like-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
    }
}
