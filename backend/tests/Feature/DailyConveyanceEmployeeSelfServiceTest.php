<?php

namespace Tests\Feature;

use App\Http\Resources\UserResource;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class DailyConveyanceEmployeeSelfServiceTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_intern_without_conveyance_role_opens_empty_own_report_and_creates_first_entry(): void
    {
        $org = $this->seedPermissions();
        $intern = $this->actingAsRole('procurement', $org);
        $this->linkEmployee($intern, 'EMP-00002', 'Intern', 'active');

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.report.id', null)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.entry_count', 0)
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_view_all', false)
            ->assertJsonPath('data.can_approve', false);

        $this->getJson('/api/v1/reporting/daily-conveyance/entries?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.groups', []);

        $created = $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-12-02',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 40,
            ]],
        ])->assertCreated();

        $entryId = $created->json('data.entries.0.id');
        $this->putJson('/api/v1/reporting/daily-conveyance/entries/'.$entryId, [
            'conveyance_date' => '2026-12-02',
            'started_from' => 'Office',
            'departure_time' => '09:00',
            'destination' => 'Client',
            'arrival_time' => '10:30',
            'transport_means' => 'bus',
            'amount' => 55,
        ])->assertOk()->assertJsonPath('data.amount', 55);

        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 12,
        ])->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->putJson('/api/v1/reporting/daily-conveyance/entries/'.$entryId, [
            'conveyance_date' => '2026-12-02',
            'started_from' => 'Office',
            'departure_time' => '09:00',
            'destination' => 'Client',
            'arrival_time' => '10:30',
            'transport_means' => 'bus',
            'amount' => 60,
        ])->assertForbidden();

        $this->assertSame(1, DailyConveyanceEntry::query()->where('user_id', $intern->id)->count());
    }

    public function test_engineer_with_employee_link_can_open_historical_report(): void
    {
        $org = $this->seedPermissions();
        $engineer = $this->actingAsRole('engineer', $org);
        $this->linkEmployee($engineer, 'EMP-00010', 'Engineer', 'active');

        $report = DailyConveyanceMonthlyReport::query()->create([
            'organization_id' => $org->id,
            'user_id' => $engineer->id,
            'report_year' => 2026,
            'report_month' => 3,
            'status' => 'draft',
        ]);
        DailyConveyanceEntry::query()->create([
            'organization_id' => $org->id,
            'monthly_report_id' => $report->id,
            'user_id' => $engineer->id,
            'conveyance_date' => '2026-03-04',
            'started_from' => 'Office',
            'departure_time' => '08:00',
            'destination' => 'Warehouse',
            'arrival_time' => '08:40',
            'transport_means' => 'bus',
            'amount' => 25,
        ]);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=3')
            ->assertOk()
            ->assertJsonPath('data.entry_count', 1)
            ->assertJsonPath('data.monthly_total', 25);
    }

    public function test_employee_cannot_view_or_create_another_employees_report(): void
    {
        $org = $this->seedPermissions();
        $intern = $this->actingAsRole('procurement', $org);
        $other = $this->actingAsRole('viewer', $org);
        $this->linkEmployee($intern, 'EMP-00011', 'Intern', 'active');
        $this->linkEmployee($other, 'EMP-00012', 'Engineer', 'active');

        Sanctum::actingAs($intern);
        app()->instance('current_organization_id', $org->id);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?user_id='.$other->id.'&year=2026&month=12')
            ->assertForbidden();

        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'user_id' => $other->id,
            'entries' => [[
                'conveyance_date' => '2026-12-03',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 10,
            ]],
        ])->assertForbidden();
    }

    public function test_employee_cannot_approve_or_reimburse(): void
    {
        $org = $this->seedPermissions();
        $owner = $this->actingAsRole('sales', $org);
        $intern = $this->actingAsRole('procurement', $org);
        $this->linkEmployee($intern, 'EMP-00013', 'Intern', 'active');

        $report = DailyConveyanceMonthlyReport::query()->create([
            'organization_id' => $org->id,
            'user_id' => $owner->id,
            'report_year' => 2026,
            'report_month' => 6,
            'status' => 'submitted',
        ]);

        Sanctum::actingAs($intern);
        app()->instance('current_organization_id', $org->id);

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/approve')
            ->assertForbidden();
        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$report->id.'/lock')
            ->assertForbidden();
    }

    public function test_terminated_employee_cannot_open_conveyance(): void
    {
        $org = $this->seedPermissions();
        $user = $this->actingAsRole('procurement', $org);
        $this->linkEmployee($user, 'EMP-00014', 'Intern', 'terminated', false);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=12')
            ->assertForbidden();
    }

    public function test_cross_organization_employee_cannot_open_another_org_report(): void
    {
        $org = $this->seedPermissions();
        $home = $this->actingAsRole('procurement', $org);
        $this->linkEmployee($home, 'EMP-00015', 'Intern', 'active');
        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-12-04',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Site',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 15,
            ]],
        ])->assertCreated();

        $other = Organization::query()->create([
            'name' => 'Other Org',
            'slug' => 'other-org-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
        $foreign = User::query()->create([
            'organization_id' => $other->id,
            'name' => 'Other Intern',
            'email' => 'other-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $foreign->assignRole('procurement');
        $this->linkEmployee($foreign, 'EMP-00015B', 'Intern', 'active');

        Sanctum::actingAs($foreign);
        app()->instance('current_organization_id', $other->id);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?user_id='.$home->id.'&year=2026&month=12')
            ->assertForbidden();

        $this->withHeader('X-Organization-Id', (string) $org->id)
            ->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=12')
            ->assertForbidden()
            ->assertJsonPath('message', 'Organization context mismatch.');

        $this->flushHeaders();

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.entry_count', 0);
    }

    public function test_on_leave_employee_can_open_own_report_and_mismatched_employee_org_cannot(): void
    {
        $org = $this->seedPermissions();
        $onLeave = $this->actingAsRole('viewer', $org);
        $this->linkEmployee($onLeave, 'EMP-00018', 'Engineer', 'on_leave');

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.entry_count', 0)
            ->assertJsonPath('data.can_edit', true);

        $other = Organization::query()->create([
            'name' => 'Mismatch Org',
            'slug' => 'mismatch-org-'.uniqid(),
            'currency' => 'BDT',
            'country' => 'BD',
        ]);
        $mismatched = $this->actingAsRole('procurement', $org);
        Employee::query()->create([
            'organization_id' => $other->id,
            'user_id' => $mismatched->id,
            'employee_code' => 'EMP-00019',
            'first_name' => 'Test',
            'last_name' => 'Mismatch',
            'email' => $mismatched->email,
            'designation' => 'Intern',
            'employment_type' => 'permanent',
            'employment_status' => 'active',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/reporting/daily-conveyance/dashboard?year=2026&month=12')
            ->assertForbidden();
    }

    public function test_login_payload_includes_self_service_permissions_without_storing_them(): void
    {
        $org = $this->seedPermissions();
        $user = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Md Imran',
            'email' => 'imran-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $user->assignRole('procurement');
        $this->linkEmployee($user, 'EMP-00016', 'Intern', 'active');

        $resource = (new UserResource($user->load('roles', 'permissions', 'employee')))
            ->toArray(Request::create('/'));
        $permissions = collect($resource['permissions'])->all();

        $this->assertContains('reporting.daily-conveyance.view', $permissions);
        $this->assertContains('reporting.daily-conveyance.create', $permissions);
        $this->assertNotContains('reporting.daily-conveyance.approve', $permissions);
        $this->assertFalse($user->hasPermissionTo('reporting.daily-conveyance.view'));
    }

    public function test_accounts_can_still_approve_a_submitted_report(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);
        $this->linkEmployee($sales, 'EMP-00017', 'Engineer', 'active');

        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);
        $this->postJson('/api/v1/reporting/daily-conveyance/entries', [
            'entries' => [[
                'conveyance_date' => '2026-05-02',
                'started_from' => 'Office',
                'departure_time' => '09:00',
                'destination' => 'Client',
                'arrival_time' => '10:00',
                'transport_means' => 'bus',
                'amount' => 50,
            ]],
        ])->assertCreated();
        $this->postJson('/api/v1/reporting/daily-conveyance/submit', [
            'year' => 2026,
            'month' => 5,
        ])->assertOk();

        $accounts = $this->actingAsRole('accounts', $org, true);
        $reportId = DailyConveyanceMonthlyReport::query()->where('user_id', $sales->id)->value('id');

        $this->postJson('/api/v1/reporting/daily-conveyance/reports/'.$reportId.'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    private function linkEmployee(
        User $user,
        string $code,
        string $designation,
        string $status,
        bool $active = true
    ): Employee {
        return Employee::query()->create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'employee_code' => $code,
            'first_name' => 'Test',
            'last_name' => $designation,
            'email' => $user->email,
            'designation' => $designation,
            'employment_type' => 'permanent',
            'employment_status' => $status,
            'is_active' => $active,
        ]);
    }
}
