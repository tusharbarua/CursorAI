<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class FinancialYearManagementTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_no_active_financial_year_returns_422_and_leaves_invoice_draft(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        FinancialYear::query()->where('organization_id', $org->id)->update(['is_active' => false]);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, '2026-07-23', 1528000);

        $response = $this->postJson("/api/v1/sales/invoices/{$invoice->id}/post");
        $response->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('financial year', strtolower((string) $response->json('message')));

        $invoice->refresh();
        $this->assertSame('draft', $invoice->status);
        $this->assertNull($invoice->journal_entry_id);
        $this->assertSame(0, JournalEntry::query()->where('organization_id', $org->id)->count());
    }

    public function test_active_financial_year_covering_invoice_date_allows_posting(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $this->ensureBdFy($org->id, activate: true);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, '2026-07-23', 100000);
        $response = $this->postJson("/api/v1/sales/invoices/{$invoice->id}/post");
        $response->assertSuccessful();

        $invoice->refresh();
        $this->assertNotNull($invoice->journal_entry_id);
        $this->assertNotSame('draft', $invoice->status);
    }

    public function test_closed_july_2026_period_blocks_posting(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $fy = $this->ensureBdFy($org->id, activate: true);

        $july = FiscalPeriod::query()
            ->where('financial_year_id', $fy->id)
            ->whereDate('start_date', '<=', '2026-07-23')
            ->whereDate('end_date', '>=', '2026-07-23')
            ->firstOrFail();
        $july->update(['is_closed' => true, 'closed_at' => now(), 'closed_by' => $admin->id]);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, '2026-07-23', 100000);
        $this->postJson("/api/v1/sales/invoices/{$invoice->id}/post")
            ->assertStatus(422)
            ->assertJsonFragment(['success' => false]);

        $invoice->refresh();
        $this->assertSame('draft', $invoice->status);
        $this->assertNull($invoice->journal_entry_id);
    }

    public function test_open_july_2026_period_permits_posting(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $this->ensureBdFy($org->id, activate: true);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, '2026-07-23', 50000);
        $this->postJson("/api/v1/sales/invoices/{$invoice->id}/post")->assertSuccessful();
    }

    public function test_overlapping_financial_years_are_rejected(): void
    {
        $org = $this->seedAccountingOrg();
        $this->actingAsRole('accounts', $org, true);
        $this->ensureBdFy($org->id, activate: false);

        $this->postJson('/api/v1/core/financial-years', [
            'name' => 'Overlap FY',
            'code' => 'FY-OVERLAP',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_active' => false,
        ])->assertStatus(422);
    }

    public function test_unauthorized_sales_role_cannot_manage_financial_years(): void
    {
        $org = $this->seedAccountingOrg();
        $this->actingAsRole('sales', $org, false);

        $this->getJson('/api/v1/core/financial-years')->assertForbidden();
        $this->postJson('/api/v1/core/financial-years', [
            'name' => 'FY X',
            'start_date' => '2028-07-01',
            'end_date' => '2029-06-30',
        ])->assertForbidden();
    }

    public function test_accounts_and_super_admin_can_manage_financial_years(): void
    {
        $org = $this->seedAccountingOrg();
        FinancialYear::query()->where('organization_id', $org->id)->update(['is_active' => false]);

        $this->actingAsRole('accounts', $org, true);
        $this->getJson('/api/v1/core/financial-years')->assertSuccessful();
        $create = $this->postJson('/api/v1/core/financial-years', [
            'name' => 'FY 2028-2029',
            'code' => 'FY2028-29',
            'start_date' => '2028-07-01',
            'end_date' => '2029-06-30',
            'is_active' => false,
        ]);
        $create->assertCreated();
        $yearId = (int) $create->json('data.id');

        $this->postJson("/api/v1/core/financial-years/{$yearId}/activate")->assertSuccessful();

        $this->actingAsRole('super-admin', $org, true);
        $this->postJson("/api/v1/core/financial-years/{$yearId}/deactivate")->assertSuccessful();
        $this->postJson("/api/v1/core/financial-years/{$yearId}/generate-periods")->assertSuccessful();
    }

    public function test_setup_command_is_idempotent(): void
    {
        $org = $this->seedAccountingOrg();
        FinancialYear::query()->where('organization_id', $org->id)->update(['is_active' => false]);

        $this->artisan('accounting:setup-financial-year', [
            '--organization' => $org->id,
            '--name' => 'FY 2030-2031',
            '--start' => '2030-07-01',
            '--end' => '2031-06-30',
            '--activate' => true,
            '--confirm' => 'YES',
        ])->assertSuccessful();

        $this->artisan('accounting:setup-financial-year', [
            '--organization' => $org->id,
            '--name' => 'FY 2030-2031',
            '--start' => '2030-07-01',
            '--end' => '2031-06-30',
            '--activate' => true,
            '--confirm' => 'YES',
        ])->assertSuccessful()
            ->expectsOutputToContain('Existing financial year reused');

        $this->assertSame(1, FinancialYear::query()
            ->where('organization_id', $org->id)
            ->whereDate('start_date', '2030-07-01')
            ->whereDate('end_date', '2031-06-30')
            ->count());
    }

    public function test_diagnose_command_is_read_only(): void
    {
        $org = $this->seedAccountingOrg();
        $before = FinancialYear::query()->count();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            $sql = ltrim($query->sql);
            if (preg_match('/^(insert|update|delete|replace|alter|drop|truncate)\b/i', $sql)) {
                $writes[] = $sql;
            }
        });

        $this->artisan('accounting:diagnose-financial-years', [
            '--organization' => $org->id,
            '--date' => '2026-07-23',
        ])->assertSuccessful()
            ->expectsOutputToContain('MODE: READ-ONLY');

        $this->assertSame([], $writes);
        $this->assertSame($before, FinancialYear::query()->count());
    }

    public function test_financial_year_with_journals_cannot_be_treated_as_deletable(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $fy = $this->ensureBdFy($org->id, activate: true);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, '2026-07-23', 25000);
        app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $this->expectException(\InvalidArgumentException::class);
        app(\App\Modules\Accounting\Services\FinancialYearService::class)->assertDeletable($fy->fresh());
    }

    public function test_posting_readiness_endpoint_reports_missing_active_year(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        FinancialYear::query()->where('organization_id', $org->id)->update(['is_active' => false]);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, '2026-07-23', 1000);
        $this->getJson("/api/v1/sales/invoices/{$invoice->id}/posting-readiness")
            ->assertSuccessful()
            ->assertJsonPath('data.ready', false);
    }

    public function test_setup_without_confirm_is_refused(): void
    {
        $org = $this->seedAccountingOrg();
        $this->artisan('accounting:setup-financial-year', [
            '--organization' => $org->id,
            '--name' => 'FY 2026-2027',
            '--start' => '2026-07-01',
            '--end' => '2027-06-30',
        ])->assertFailed()
            ->expectsOutputToContain('REFUSED');
    }

    protected function ensureBdFy(int $orgId, bool $activate): FinancialYear
    {
        $year = FinancialYear::query()
            ->where('organization_id', $orgId)
            ->orderBy('id')
            ->firstOrFail();

        // Seeded test FY spans 2025–2027; ensure full monthly periods (incl. Jul 2026).
        app(\App\Modules\Accounting\Services\AccountingPeriodService::class)
            ->ensurePeriodsForFinancialYear($year);

        FinancialYear::query()->where('organization_id', $orgId)->update(['is_active' => false]);

        // Refresh so Eloquent does not skip the activate write (stale in-memory true).
        $year->refresh();
        $year->forceFill([
            'is_active' => $activate,
            'is_closed' => false,
            'closed_at' => null,
            'closed_by' => null,
        ])->save();

        FiscalPeriod::query()
            ->where('financial_year_id', $year->id)
            ->whereDate('start_date', '<=', '2026-07-23')
            ->whereDate('end_date', '>=', '2026-07-23')
            ->update([
                'is_closed' => false,
                'closed_at' => null,
                'closed_by' => null,
            ]);

        return $year->fresh(['fiscalPeriods']);
    }

    protected function makeDraftInvoice(
        int $orgId,
        int $userId,
        int $customerId,
        string $date,
        float $total
    ): Invoice {
        $invoice = Invoice::query()->create([
            'organization_id' => $orgId,
            'invoice_number' => 'INV-'.uniqid(),
            'invoice_type' => 'standard',
            'customer_id' => $customerId,
            'invoice_date' => $date,
            'due_date' => $date,
            'status' => 'draft',
            'subtotal' => $total,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'balance_amount' => $total,
            'currency' => 'BDT',
            'tax_treatment' => 'zero_rated',
            'created_by' => $userId,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $orgId,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Rooftop solar package',
            'quantity' => 1,
            'unit' => 'Job',
            'unit_price' => $total,
            'line_total' => $total,
        ]);

        return $invoice->fresh('lines');
    }
}
