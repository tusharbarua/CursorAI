<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseAttachment;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Sales\Models\Customer;
use App\Support\RolePermissionMaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class ProjectExpenseAccessTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_sales_can_create_expense_tracking_project_with_created_by(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);
        $customer = $this->makeCustomer($org->id);

        $response = $this->postJson('/api/v1/projects', [
            'project_code' => 'EXP-SALES-1',
            'name' => 'Sales Expense Project',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
        ]);

        $response->assertCreated();
        $this->assertSame($sales->id, (int) $response->json('data.created_by'));
        $this->assertDatabaseHas('projects', [
            'project_code' => 'EXP-SALES-1',
            'created_by' => $sales->id,
        ]);
    }

    public function test_engineer_can_create_expense_tracking_project(): void
    {
        $org = $this->seedPermissions();
        $engineer = $this->actingAsRole('engineer', $org);
        $customer = $this->makeCustomer($org->id);

        $response = $this->postJson('/api/v1/projects', [
            'project_code' => 'EXP-ENG-1',
            'name' => 'Engineer Expense Project',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
        ]);

        $response->assertCreated();
        $this->assertSame($engineer->id, (int) $response->json('data.created_by'));
    }

    public function test_sales_sees_own_projects_but_not_another_sales_private_project(): void
    {
        $org = $this->seedPermissions();
        $salesA = $this->actingAsRole('sales', $org);
        $own = $this->makeProject($org->id, $salesA->id, 'Own');
        $salesB = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Sales B',
            'email' => 'sales-b-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $salesB->assignRole('sales');
        $other = $this->makeProject($org->id, $salesB->id, 'Other');

        Sanctum::actingAs($salesA);
        app()->instance('current_organization_id', $org->id);

        $response = $this->getJson('/api/v1/projects?expense_access=own');
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($own->id, $ids);
        $this->assertNotContains($other->id, $ids);

        $this->getJson("/api/v1/projects/{$other->id}/expense-tracking/dashboard")
            ->assertForbidden();
    }

    public function test_super_admin_accounts_director_and_hr_can_view_all_projects(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);
        $project = $this->makeProject($org->id, $sales->id, 'Supervised');

        foreach (['super-admin', 'accounts', 'director', 'hr'] as $role) {
            $user = $this->actingAsRole($role, $org, true);
            $list = $this->getJson('/api/v1/projects?expense_access=all');
            $list->assertOk();
            $ids = collect($list->json('data'))->pluck('id')->all();
            $this->assertContains($project->id, $ids, "{$role} should see all expense projects");

            $this->getJson("/api/v1/projects/{$project->id}/expense-tracking/dashboard")
                ->assertOk();
        }
    }

    public function test_creator_name_and_role_are_returned_on_project_list(): void
    {
        $org = $this->seedPermissions();
        $sales = $this->actingAsRole('sales', $org);
        $this->makeProject($org->id, $sales->id, 'Named');

        $admin = $this->actingAsRole('super-admin', $org, true);
        $response = $this->getJson('/api/v1/projects?expense_access=all');
        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('name', 'Named Expense Project');
        $this->assertNotNull($row);
        $this->assertSame($sales->id, (int) $row['created_by']);
        $this->assertSame($sales->name, $row['creator']['name']);
        $this->assertContains('sales', $row['creator']['roles']);
    }

    public function test_unauthorized_attachment_access_returns_403(): void
    {
        Storage::fake('local');
        $org = $this->seedPermissions();
        $salesA = $this->actingAsRole('sales', $org);
        $project = $this->makeProject($org->id, $salesA->id, 'Attach');
        $entry = ProjectExpenseEntry::query()->create([
            'organization_id' => $org->id,
            'project_id' => $project->id,
            'entry_date' => now()->toDateString(),
            'expense_type' => 'material',
            'total_amount' => 100,
            'status' => 'submitted',
            'created_by' => $salesA->id,
            'updated_by' => $salesA->id,
        ]);
        $path = 'project-expenses/'.$project->id.'/receipt.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 test');
        $attachment = ProjectExpenseAttachment::query()->create([
            'organization_id' => $org->id,
            'project_id' => $project->id,
            'expense_entry_id' => $entry->id,
            'file_path' => $path,
            'original_file_name' => 'receipt.pdf',
            'mime_type' => 'application/pdf',
            'uploaded_by' => $salesA->id,
        ]);

        $salesB = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Sales Other',
            'email' => 'sales-other-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $salesB->assignRole('sales');
        Sanctum::actingAs($salesB);
        app()->instance('current_organization_id', $org->id);

        $this->getJson("/api/v1/projects/{$project->id}/expense-tracking/attachments/{$attachment->id}/download")
            ->assertForbidden();
    }

    public function test_organization_scoping_blocks_cross_org_expense_access(): void
    {
        $orgA = $this->seedPermissions();
        $salesA = $this->actingAsRole('sales', $orgA);
        $projectA = $this->makeProject($orgA->id, $salesA->id, 'OrgA');

        $orgB = $this->seedPermissions();
        $adminB = $this->actingAsRole('super-admin', $orgB, true);

        $this->getJson("/api/v1/projects/{$projectA->id}/expense-tracking/dashboard")
            ->assertNotFound();
    }

    public function test_expense_permission_seeding_is_idempotent_and_grants_accounts_project_view(): void
    {
        $this->seedPermissions();
        $first = RolePermissionMaster::ensure();
        $second = RolePermissionMaster::ensure();

        $this->assertIsArray($first);
        $this->assertIsArray($second);

        $accounts = \App\Models\Role::where('name', 'accounts')->first();
        $this->assertNotNull($accounts);
        $this->assertTrue($accounts->hasPermissionTo('projects.projects.view'));
        $this->assertTrue($accounts->hasPermissionTo('projects.project-expenses.view'));

        $hr = \App\Models\Role::where('name', 'hr')->first();
        $this->assertNotNull($hr);
        $this->assertTrue($hr->hasPermissionTo('projects.projects.view'));
        $this->assertTrue($hr->hasPermissionTo('projects.project-expenses.view'));
    }

    public function test_legacy_projects_without_created_by_are_preserved(): void
    {
        $org = $this->seedPermissions();
        $admin = $this->actingAsAdmin($org);
        $customer = $this->makeCustomer($org->id);

        $legacy = Project::query()->create([
            'organization_id' => $org->id,
            'project_code' => 'LEGACY-1',
            'name' => 'Legacy Project',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => null,
        ]);

        $this->assertNull($legacy->fresh()->created_by);
        $this->assertDatabaseHas('projects', ['id' => $legacy->id, 'name' => 'Legacy Project']);
    }

    private function makeCustomer(int $organizationId): Customer
    {
        return Customer::query()->create([
            'organization_id' => $organizationId,
            'code' => 'CUST-'.uniqid(),
            'name' => 'Expense Customer',
            'customer_type' => 'commercial',
            'phone' => '+8801711'.substr((string) random_int(1000000, 9999999), 0, 7),
            'status' => 'active',
            'is_active' => true,
        ]);
    }

    private function makeProject(int $organizationId, int $createdBy, string $suffix): Project
    {
        $customer = $this->makeCustomer($organizationId);

        return Project::query()->create([
            'organization_id' => $organizationId,
            'project_code' => 'PRJ-'.$suffix.'-'.uniqid(),
            'name' => $suffix.' Expense Project',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => $createdBy,
        ]);
    }
}
