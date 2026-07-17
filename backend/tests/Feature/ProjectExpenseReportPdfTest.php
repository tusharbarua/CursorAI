<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Models\ProjectExpenseLine;
use App\Modules\Projects\Models\ProjectExpenseReport;
use App\Modules\Sales\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\TestCase;

class ProjectExpenseReportPdfTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;

    public function test_expense_pdf_returns_valid_pdf_bytes_for_project_with_expenses(): void
    {
        [$org, $admin, $project] = $this->seedExpenseProject();
        $this->createSubmittedExpense($project, $admin, 1500.5);

        $create = $this->postJson("/api/v1/projects/{$project->id}/expense-tracking/reports", []);
        $create->assertCreated();
        $reportId = (int) $create->json('data.id');

        $response = $this->get("/api/v1/projects/{$project->id}/expense-tracking/reports/{$reportId}/pdf");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertNotFalse($body);
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertGreaterThan(1000, strlen($body));
        $this->assertStringContainsString('Project-Expense-Report-', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_expense_pdf_succeeds_for_project_with_no_expenses(): void
    {
        [, , $project] = $this->seedExpenseProject();

        $create = $this->postJson("/api/v1/projects/{$project->id}/expense-tracking/reports", []);
        $create->assertCreated();
        $reportId = (int) $create->json('data.id');

        $response = $this->get("/api/v1/projects/{$project->id}/expense-tracking/reports/{$reportId}/pdf");

        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertGreaterThan(500, strlen($response->getContent()));
    }

    public function test_expense_pdf_forbidden_for_unauthorized_role_returns_json_not_pdf(): void
    {
        [$org, $admin, $project] = $this->seedExpenseProject();
        $this->createSubmittedExpense($project, $admin, 100);

        $viewer = User::query()->create([
            'organization_id' => $org->id,
            'name' => 'Procurement User',
            'email' => 'procurement-'.uniqid().'@alektra.com.bd',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $viewer->assignRole('procurement');
        Sanctum::actingAs($viewer);
        app()->instance('current_organization_id', $org->id);

        $report = ProjectExpenseReport::query()->create([
            'organization_id' => $org->id,
            'project_id' => $project->id,
            'report_no' => 'ALR-EXP-TEST-1',
            'generated_by' => $admin->id,
            'generated_at' => now(),
        ]);

        $response = $this->getJson("/api/v1/projects/{$project->id}/expense-tracking/reports/{$report->id}/pdf");

        $response->assertForbidden();
        $this->assertStringNotContainsString('%PDF-', $response->getContent());
        $response->assertJsonStructure(['success', 'message']);
    }

    public function test_expense_pdf_missing_report_returns_404(): void
    {
        [, , $project] = $this->seedExpenseProject();

        $response = $this->getJson("/api/v1/projects/{$project->id}/expense-tracking/reports/999999/pdf");

        $response->assertNotFound();
        $this->assertStringNotContainsString('%PDF-', $response->getContent());
    }

    public function test_expense_pdf_rejects_cross_project_report(): void
    {
        [$org, $admin, $projectA] = $this->seedExpenseProject('A');
        [, , $projectB] = $this->seedExpenseProject('B', $org, $admin);

        $report = ProjectExpenseReport::query()->create([
            'organization_id' => $org->id,
            'project_id' => $projectA->id,
            'report_no' => 'ALR-EXP-CROSS',
            'generated_by' => $admin->id,
            'generated_at' => now(),
        ]);

        $response = $this->getJson("/api/v1/projects/{$projectB->id}/expense-tracking/reports/{$report->id}/pdf");

        $response->assertNotFound();
    }

    public function test_expense_pdf_totals_match_saved_expense_amount(): void
    {
        [, $admin, $project] = $this->seedExpenseProject();
        $this->createSubmittedExpense($project, $admin, 2500.25);

        $create = $this->postJson("/api/v1/projects/{$project->id}/expense-tracking/reports", []);
        $reportId = (int) $create->json('data.id');
        $response = $this->get("/api/v1/projects/{$project->id}/expense-tracking/reports/{$reportId}/pdf");

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertGreaterThan(1000, strlen($body));
        // DomPDF embeds text; amount should appear in the stream for DejaVu Sans.
        $this->assertTrue(
            str_contains($body, '2500') || str_contains($body, '2,500'),
            'PDF should include the expense total amount'
        );
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: User, 2: Project}
     */
    private function seedExpenseProject(string $suffix = '1', $org = null, $admin = null): array
    {
        $org ??= $this->seedPermissions();
        $admin ??= $this->actingAsAdmin($org);

        $customer = Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'CUST-EXP-'.$suffix.'-'.uniqid(),
            'name' => 'Expense Customer '.$suffix,
            'customer_type' => 'residential',
            'phone' => '+8801711'.substr((string) random_int(1000000, 9999999), 0, 7),
            'status' => 'active',
            'is_active' => true,
        ]);

        $project = Project::query()->create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-EXP-'.$suffix.'-'.uniqid(),
            'name' => 'Expense Project '.$suffix,
            'customer_id' => $customer->id,
            'project_type' => 'on_grid',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 5,
            'capacity_kw' => 10,
            'contract_value' => 500000,
            'district' => 'Dhaka',
            'site_address' => 'Dhaka Site',
            'project_manager_id' => $admin->id,
        ]);

        return [$org, $admin, $project];
    }

    private function createSubmittedExpense(Project $project, User $user, float $amount): void
    {
        $entry = ProjectExpenseEntry::query()->create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'entry_date' => now()->toDateString(),
            'expense_type' => 'material',
            'total_amount' => $amount,
            'remarks' => 'Test materials',
            'status' => 'submitted',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        ProjectExpenseLine::query()->create([
            'expense_entry_id' => $entry->id,
            'line_no' => 1,
            'description' => 'Cable and accessories',
            'amount' => $amount,
        ]);
    }
}
