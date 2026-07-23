<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class DiagnoseQuotationBillingCommandTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_repair_option_is_refused_with_nonzero_exit(): void
    {
        $this->artisan('invoices:diagnose-quotation-billing', [
            '--repair' => true,
            '--customer-name' => 'Anyone',
            '--project-name' => 'Anything',
        ])->assertFailed()
            ->expectsOutputToContain('REFUSED');
    }

    public function test_unknown_customer_returns_clear_error(): void
    {
        $this->seedAccountingOrg();

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Definitely Missing Customer XYZ',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertFailed()
            ->expectsOutputToContain('No customer matched');
    }

    public function test_unknown_project_returns_clear_error(): void
    {
        $ctx = $this->seedDiamondRelationship();

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => 'Definitely Missing Project XYZ',
        ])->assertFailed()
            ->expectsOutputToContain('No project matched');
    }

    public function test_ambiguous_customer_match_refuses_silent_selection(): void
    {
        $org = $this->seedAccountingOrg();
        Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'C-'.uniqid(),
            'name' => 'Diamond Probashi Tower East',
            'phone' => '01700000001',
            'status' => 'active',
            'currency' => 'BDT',
        ]);
        Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'C-'.uniqid(),
            'name' => 'Diamond Probashi Tower West',
            'phone' => '01700000002',
            'status' => 'active',
            'currency' => 'BDT',
        ]);

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertFailed()
            ->expectsOutputToContain('Ambiguous customer match');
    }

    public function test_ambiguous_project_match_refuses_silent_selection(): void
    {
        $org = $this->seedAccountingOrg();
        $customer = Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'C-'.uniqid(),
            'name' => 'Diamond Probashi Tower',
            'phone' => '01700000003',
            'status' => 'active',
            'currency' => 'BDT',
        ]);
        $this->makeProject($org->id, $customer->id, '15 KW Rooftop Solar A');
        $this->makeProject($org->id, $customer->id, '15 KW Rooftop Solar B');

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertFailed()
            ->expectsOutputToContain('Ambiguous project match');
    }

    public function test_customer_and_project_filters_are_independent(): void
    {
        $ctx = $this->seedDiamondRelationship();

        // A second project whose name contains "Diamond" must NOT be required / selected.
        $this->makeProject($ctx['org']->id, $ctx['customer']->id, 'Diamond Marketing Campaign');

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful()
            ->expectsOutputToContain('Matched customer name: Diamond Probashi Tower')
            ->expectsOutputToContain('Matched project name: 15 KW Rooftop Solar')
            ->expectsOutputToContain('project name is NOT assumed to contain customer tokens')
            ->doesntExpectOutputToContain('Diamond Marketing Campaign');
    }

    public function test_diamond_probashi_fifteen_kw_case_a_classification(): void
    {
        $this->seedDiamondRelationship();

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful()
            ->expectsOutputToContain('MODE: READ-ONLY')
            ->expectsOutputToContain('CLASSIFICATION: Case A')
            ->expectsOutputToContain('AR = 0 is correct')
            ->expectsOutputToContain('EXPECTED / correct')
            ->expectsOutputToContain('Recommended next action (NOT applied)')
            ->expectsOutputToContain('No data was modified');
    }

    public function test_case_b_unposted_invoice_classification(): void
    {
        $ctx = $this->seedDiamondRelationship();
        $this->makeInvoice($ctx, [
            'status' => 'draft',
            'total_amount' => 500000,
            'balance_amount' => 500000,
            'journal_entry_id' => null,
        ]);

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful()
            ->expectsOutputToContain('CLASSIFICATION: Case B')
            ->expectsOutputToContain('AR = 0 remains correct until posting');
    }

    public function test_case_c_zero_total_invoice_identified(): void
    {
        $ctx = $this->seedDiamondRelationship();
        $journal = $this->makeBalancedJournal($ctx, withCustomerOnAr: true);
        $this->makeInvoice($ctx, [
            'status' => 'unpaid',
            'total_amount' => 0,
            'balance_amount' => 0,
            'journal_entry_id' => $journal->id,
        ]);

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful()
            ->expectsOutputToContain('CLASSIFICATION: Case C')
            ->expectsOutputToContain('ZERO TOTAL')
            ->expectsOutputToContain('SUSPICIOUS');
    }

    public function test_case_c_missing_journal_identified(): void
    {
        $ctx = $this->seedDiamondRelationship();
        $this->makeInvoice($ctx, [
            'status' => 'unpaid',
            'total_amount' => 500000,
            'balance_amount' => 500000,
            'journal_entry_id' => null,
        ]);

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful()
            ->expectsOutputToContain('CLASSIFICATION: Case C')
            ->expectsOutputToContain('MISSING')
            ->expectsOutputToContain('journal');
    }

    public function test_case_c_ar_line_missing_customer_id_identified(): void
    {
        $ctx = $this->seedDiamondRelationship();
        $journal = $this->makeBalancedJournal($ctx, withCustomerOnAr: false);
        $this->makeInvoice($ctx, [
            'status' => 'unpaid',
            'total_amount' => 500000,
            'balance_amount' => 500000,
            'journal_entry_id' => $journal->id,
        ]);

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful()
            ->expectsOutputToContain('CLASSIFICATION: Case C')
            ->expectsOutputToContain('customer_id: MISSING');
    }

    public function test_command_is_read_only_and_does_not_modify_records(): void
    {
        $ctx = $this->seedDiamondRelationship();

        $before = [
            'customers' => Customer::query()->count(),
            'projects' => Project::query()->count(),
            'quotations' => Quotation::query()->count(),
            'invoices' => Invoice::query()->count(),
            'journal_entries' => JournalEntry::query()->count(),
            'journal_entry_lines' => JournalEntryLine::query()->count(),
            'customer_updated_at' => $ctx['customer']->fresh()->updated_at?->toDateTimeString(),
            'project_updated_at' => $ctx['project']->fresh()->updated_at?->toDateTimeString(),
            'quotation_updated_at' => $ctx['quotation']->fresh()->updated_at?->toDateTimeString(),
            'quotation_status' => $ctx['quotation']->fresh()->status,
        ];

        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            $sql = ltrim($query->sql);
            if (preg_match('/^(insert|update|delete|replace|alter|drop|truncate|create)\b/i', $sql)) {
                // Ignore SQLite/Laravel internal savepoints and refresh-database noise already finished.
                if (preg_match('/\b(savepoint|release|rollback|pragma)\b/i', $sql)) {
                    return;
                }
                $writes[] = $sql;
            }
        });

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
        ])->assertSuccessful();

        $this->assertSame([], $writes, 'Diagnose command issued write SQL: '.implode(' | ', $writes));

        $this->assertSame($before['customers'], Customer::query()->count());
        $this->assertSame($before['projects'], Project::query()->count());
        $this->assertSame($before['quotations'], Quotation::query()->count());
        $this->assertSame($before['invoices'], Invoice::query()->count());
        $this->assertSame($before['journal_entries'], JournalEntry::query()->count());
        $this->assertSame($before['journal_entry_lines'], JournalEntryLine::query()->count());
        $this->assertSame($before['customer_updated_at'], $ctx['customer']->fresh()->updated_at?->toDateTimeString());
        $this->assertSame($before['project_updated_at'], $ctx['project']->fresh()->updated_at?->toDateTimeString());
        $this->assertSame($before['quotation_updated_at'], $ctx['quotation']->fresh()->updated_at?->toDateTimeString());
        $this->assertSame($before['quotation_status'], $ctx['quotation']->fresh()->status);
    }

    /**
     * @return array{org: \App\Modules\Core\Models\Organization, customer: Customer, project: Project, quotation: Quotation}
     */
    protected function seedDiamondRelationship(): array
    {
        $org = $this->seedAccountingOrg();
        $customer = Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'C-'.uniqid(),
            'name' => 'Diamond Probashi Tower',
            'phone' => '01735954844',
            'status' => 'active',
            'currency' => 'BDT',
        ]);
        $project = $this->makeProject($org->id, $customer->id, '15 KW Rooftop Solar');
        $quotation = Quotation::query()->create([
            'organization_id' => $org->id,
            'quotation_number' => 'QTN-'.uniqid(),
            'customer_id' => $customer->id,
            'project_id' => $project->id,
            'converted_project_id' => $project->id,
            'title' => '15 KW Rooftop Solar',
            'quotation_date' => now()->toDateString(),
            'status' => 'approved',
            'outcome_status' => 'sold',
            'approved_at' => now(),
            'subtotal' => 500000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'vat_rate' => 0,
            'vat_enabled' => false,
            'total_amount' => 500000,
            'currency' => 'BDT',
        ]);
        QuotationLine::query()->create([
            'organization_id' => $org->id,
            'quotation_id' => $quotation->id,
            'line_number' => 1,
            'description' => '15 KW rooftop solar package',
            'quantity' => 1,
            'unit' => 'Job',
            'unit_price' => 500000,
            'line_total' => 500000,
        ]);

        return compact('org', 'customer', 'project', 'quotation');
    }

    protected function makeProject(int $orgId, int $customerId, string $name): Project
    {
        return Project::query()->create([
            'organization_id' => $orgId,
            'project_code' => 'PRJ-'.uniqid(),
            'name' => $name,
            'customer_id' => $customerId,
            'status' => 'active',
            'project_type' => 'on_grid',
            'capacity_kw' => 15,
            'contract_value' => 500000,
        ]);
    }

    /**
     * @param  array{org: \App\Modules\Core\Models\Organization, customer: Customer, project: Project, quotation: Quotation}  $ctx
     * @param  array<string, mixed>  $overrides
     */
    protected function makeInvoice(array $ctx, array $overrides): Invoice
    {
        $total = (float) ($overrides['total_amount'] ?? 500000);
        $invoice = Invoice::query()->create(array_merge([
            'organization_id' => $ctx['org']->id,
            'invoice_number' => 'INV-'.uniqid(),
            'invoice_type' => 'standard',
            'customer_id' => $ctx['customer']->id,
            'project_id' => $ctx['project']->id,
            'quotation_id' => $ctx['quotation']->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => 'draft',
            'subtotal' => $total,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => $total,
            'paid_amount' => 0,
            'balance_amount' => $total,
            'currency' => 'BDT',
        ], $overrides));

        InvoiceLine::query()->create([
            'organization_id' => $ctx['org']->id,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => '15 KW Rooftop Solar Project',
            'quantity' => 1,
            'unit' => 'Job',
            'unit_price' => $total,
            'line_total' => $total,
        ]);

        return $invoice->fresh('lines');
    }

    /**
     * @param  array{org: \App\Modules\Core\Models\Organization, customer: Customer, project: Project, quotation: Quotation}  $ctx
     */
    protected function makeBalancedJournal(array $ctx, bool $withCustomerOnAr): JournalEntry
    {
        $fy = FinancialYear::query()->where('organization_id', $ctx['org']->id)->firstOrFail();
        $ar = ChartOfAccount::query()
            ->where('organization_id', $ctx['org']->id)
            ->where(function ($q) {
                $q->where('code', 'like', '%AR%')
                    ->orWhere('name', 'like', '%Receivable%');
            })
            ->orderBy('id')
            ->first()
            ?? ChartOfAccount::query()->where('organization_id', $ctx['org']->id)->orderBy('id')->firstOrFail();
        $revenue = ChartOfAccount::query()
            ->where('organization_id', $ctx['org']->id)
            ->where('id', '!=', $ar->id)
            ->orderBy('id')
            ->firstOrFail();

        $journal = JournalEntry::query()->create([
            'organization_id' => $ctx['org']->id,
            'financial_year_id' => $fy->id,
            'entry_number' => 'JE-'.uniqid(),
            'entry_date' => now()->toDateString(),
            'posting_date' => now()->toDateString(),
            'entry_type' => 'auto',
            'status' => 'posted',
            'narration' => 'Diagnostic fixture journal',
            'total_debit' => 500000,
            'total_credit' => 500000,
            'currency' => 'BDT',
        ]);

        JournalEntryLine::query()->create([
            'organization_id' => $ctx['org']->id,
            'journal_entry_id' => $journal->id,
            'account_id' => $ar->id,
            'line_number' => 1,
            'debit' => 500000,
            'credit' => 0,
            'description' => 'Accounts Receivable',
            'customer_id' => $withCustomerOnAr ? $ctx['customer']->id : null,
            'project_id' => $ctx['project']->id,
        ]);
        JournalEntryLine::query()->create([
            'organization_id' => $ctx['org']->id,
            'journal_entry_id' => $journal->id,
            'account_id' => $revenue->id,
            'line_number' => 2,
            'debit' => 0,
            'credit' => 500000,
            'description' => 'Sales Revenue',
            'customer_id' => $ctx['customer']->id,
            'project_id' => $ctx['project']->id,
        ]);

        return $journal;
    }
}
