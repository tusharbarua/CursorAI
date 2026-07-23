<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Models\TaxCode;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\QuotationBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class InvoiceQuotationBillingTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_billable_quotations_exclude_draft_rejected_and_other_customers(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $other = $this->makeCustomer($org->id);

        $approved = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000);
        $this->makeQuotation($org->id, $customer->id, $admin->id, 'draft', 500000);
        $this->makeQuotation($org->id, $customer->id, $admin->id, 'rejected', 400000);
        $this->makeQuotation($org->id, $other->id, $admin->id, 'approved', 900000);

        $response = $this->getJson('/api/v1/sales/invoices/billable-quotations?customer_id='.$customer->id);
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('quotation_id')->all();

        $this->assertSame([$approved->id], $ids);
    }

    public function test_lump_sum_create_from_approved_quotation_defaults_remaining_amount(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000, vatEnabled: false);

        $response = $this->postJson('/api/v1/sales/invoices', [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'due_date' => '2026-08-21',
            'vat_pricing_mode' => 'zero',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.total_amount', 1200000);
        $response->assertJsonPath('data.vat_amount', 0);
        $response->assertJsonPath('data.vat_pricing_mode', 'zero');
        $response->assertJsonPath('data.approved_quotation_reference', $quotation->quotation_number);
        $this->assertSame(1, count($response->json('data.lines')));
        $this->assertSame('Job', $response->json('data.lines.0.unit'));
        $this->assertEquals(1200000, (float) $response->json('data.lines.0.unit_price'));
        $this->assertStringContainsString('kW', (string) $response->json('data.lines.0.description'));
    }

    public function test_exclusive_vat_lump_sum_defaults_to_remaining_grand_total(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 115000, vatRate: 15, vatInclusive: false);

        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'exclusive',
            'vat_rate' => 15,
        ]);

        $this->assertEquals(100000, (float) $invoice->subtotal);
        $this->assertEquals(15000, (float) $invoice->vat_amount);
        $this->assertEquals(115000, (float) $invoice->total_amount);
        $this->assertEquals(100000, (float) $invoice->lines->first()->unit_price);
    }

    public function test_progress_invoice_defaults_to_remaining_billable(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000, vatEnabled: false);

        $first = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'partial',
            'invoice_date' => '2026-07-01',
            'vat_pricing_mode' => 'zero',
            'lines' => [[
                'description' => 'Progress 1',
                'quantity' => 1,
                'unit' => 'Job',
                'unit_price' => 400000,
                'vat_rate' => 0,
            ]],
        ]);
        app(InvoiceService::class)->postInvoice($first, $admin->id);

        $remaining = app(QuotationBillingService::class)->remainingBillable($quotation->fresh());
        $this->assertEquals(800000, $remaining);

        $second = $this->postJson('/api/v1/sales/invoices', [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'partial',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
        ])->assertCreated();

        $this->assertEquals(800000, (float) $second->json('data.total_amount'));
    }

    public function test_fully_invoiced_quotation_excluded_from_billable_list(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 100000, vatEnabled: false);

        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
        ]);
        app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $response = $this->getJson('/api/v1/sales/invoices/billable-quotations?customer_id='.$customer->id);
        $response->assertOk();
        $this->assertSame([], $response->json('data'));
    }

    public function test_over_invoice_is_blocked_without_override(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 100000, vatEnabled: false);

        $response = $this->postJson('/api/v1/sales/invoices', [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'partial',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
            'lines' => [[
                'description' => 'Too much',
                'quantity' => 1,
                'unit' => 'Job',
                'unit_price' => 150000,
                'vat_rate' => 0,
            ]],
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('exceeds the remaining billable', (string) data_get($response->json(), 'errors.total_amount.0'));
    }

    public function test_zero_vat_posting_has_no_output_vat_line(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000, vatEnabled: false);

        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
        ]);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $this->assertNotNull($posted->journal_entry_id);
        $this->assertEquals(0, (float) $posted->vat_amount);

        $lines = JournalEntryLine::query()->where('journal_entry_id', $posted->journal_entry_id)->get();
        $this->assertTrue($lines->contains(fn ($l) => (float) $l->debit > 0 && $l->customer_id === $customer->id));
        $this->assertFalse($lines->contains(fn ($l) => str_contains(strtolower((string) $l->description), 'output vat')));
        $this->assertEquals(
            round($lines->sum('debit'), 4),
            round($lines->sum('credit'), 4)
        );
    }

    public function test_vat_exclusive_totals_and_posting(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 115000, vatRate: 15, vatInclusive: false);

        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'partial',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'exclusive',
            'vat_rate' => 15,
            'lines' => [[
                'description' => 'Taxable lump',
                'quantity' => 1,
                'unit' => 'Job',
                'unit_price' => 100000,
                'vat_rate' => 15,
            ]],
        ]);

        $this->assertEquals(100000, (float) $invoice->subtotal);
        $this->assertEquals(15000, (float) $invoice->vat_amount);
        $this->assertEquals(115000, (float) $invoice->total_amount);

        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertSame(1, JournalEntry::query()->where('id', $posted->journal_entry_id)->count());
    }

    public function test_posted_invoice_cannot_be_edited_or_deleted(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 50000, vatEnabled: false);
        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
        ]);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $this->putJson('/api/v1/sales/invoices/'.$posted->id, [
            'notes' => 'edit attempt',
        ])->assertStatus(409);

        $this->deleteJson('/api/v1/sales/invoices/'.$posted->id)->assertStatus(409);
    }

    public function test_approved_deal_without_posted_invoice_keeps_ar_zero(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000, vatEnabled: false);

        $overview = app(QuotationBillingService::class)->customerBillingOverview($org->id, $customer->id);

        $this->assertEquals(1200000, $overview['commercial']['approved_quotation_value']);
        $this->assertEquals(1200000, $overview['commercial']['unbilled_contract_value']);
        $this->assertEquals(0, $overview['accounting']['accounts_receivable']);
        $this->assertEquals(0, $overview['accounting']['posted_invoice_value']);
    }

    public function test_zero_amount_create_path_is_rejected_without_quotation_lines(): void
    {
        [$org, , $customer] = $this->seedInvoiceActor();

        // Legacy frontend bug: customer only + zero-priced line, no quotation.
        $response = $this->postJson('/api/v1/sales/invoices', [
            'customer_id' => $customer->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'exclusive',
            'lines' => [[
                'description' => 'Solar PV supply',
                'quantity' => 1,
                'unit' => 'system',
                'unit_price' => 0,
                'vat_rate' => 15,
            ]],
        ]);

        $response->assertStatus(422);
        $this->assertTrue(
            filled(data_get($response->json(), 'errors.quotation_id'))
            || filled(data_get($response->json(), 'message'))
        );
    }

    public function test_invoice_pdf_omits_buyer_vat_registration_for_zero_vat(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000, vatEnabled: false);
        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
            'work_order_reference' => 'WO-100',
            'work_order_date' => '2026-07-20',
        ]);

        $html = view('pdf.invoice', [
            'invoice' => $invoice->load(['customer', 'project', 'lines', 'quotation', 'template']),
            'template' => null,
            'customer' => $invoice->customer,
            'lines' => $invoice->lines,
            'verificationCode' => $invoice->verification_code,
            'verificationUrl' => 'https://example.test/verify',
            'qrUrl' => 'data:image/png;base64,xx',
            'bankDetails' => [
                'account_name' => 'Alektra Renewable',
                'bank_name' => 'Test Bank',
                'account_number' => '123',
            ],
        ])->render();

        $this->assertStringNotContainsString('Buyer & VAT Registration', $html);
        $this->assertStringNotContainsString('BUYER & VAT REGISTRATION', $html);
        $this->assertStringContainsString('BILL TO', $html);
        $this->assertStringContainsString('INVOICE', $html);
        $this->assertStringContainsString($quotation->quotation_number, $html);
        $this->assertStringContainsString('WO-100', $html);
        $this->assertStringContainsString('Bank Account Information', $html);
        $this->assertStringNotContainsString('VAT Summary (Mushak)', $html);
    }

    public function test_zero_rated_tax_code_exists_for_org(): void
    {
        $org = $this->seedAccountingOrg();
        $this->assertTrue(
            TaxCode::query()
                ->where('organization_id', $org->id)
                ->where('treatment', TaxCode::TREATMENT_ZERO_RATED)
                ->where('rate', 0)
                ->where('is_active', true)
                ->exists()
        );
    }

    public function test_vat_inclusive_totals_extract_vat_from_entered_price(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 115000, vatRate: 15, vatInclusive: true);

        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'inclusive',
            'vat_rate' => 15,
        ]);

        $this->assertEquals(115000, (float) $invoice->total_amount);
        $this->assertEquals(15000, (float) $invoice->vat_amount);
        $this->assertEquals(100000, (float) $invoice->subtotal);
    }

    public function test_adhoc_invoice_rejected_for_sales_role(): void
    {
        $org = $this->seedAccountingOrg();
        $sales = $this->actingAsRole('sales', $org, true);
        Sanctum::actingAs($sales);
        app()->instance('current_organization_id', $org->id);
        $customer = $this->makeCustomer($org->id);

        $response = $this->postJson('/api/v1/sales/invoices', [
            'customer_id' => $customer->id,
            'invoice_billing_type' => 'adhoc',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
            'lines' => [[
                'description' => 'Adhoc charge',
                'quantity' => 1,
                'unit' => 'Job',
                'unit_price' => 5000,
                'vat_rate' => 0,
            ]],
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Accounts and Super Admin', (string) data_get($response->json(), 'errors.invoice_billing_type.0'));
    }

    public function test_approved_unposted_financial_edit_resets_approval(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $quotation = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 50000, vatEnabled: false);
        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
        ]);
        $invoice->update(['document_status' => 'approved']);

        $updated = app(InvoiceService::class)->update($invoice->fresh(), [
            'lines' => [[
                'description' => 'Revised lump',
                'quantity' => 1,
                'unit' => 'Job',
                'unit_price' => 40000,
                'vat_rate' => 0,
            ]],
        ], $admin->id);

        $this->assertSame('draft', $updated->document_status);
        $this->assertEquals(40000, (float) $updated->total_amount);
    }

    public function test_revoked_and_superseded_quotations_excluded_from_billable_list(): void
    {
        [$org, $admin, $customer] = $this->seedInvoiceActor();
        $kept = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 100000, vatEnabled: false);
        $revoked = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 200000, vatEnabled: false);
        $revoked->update(['verification_revoked_at' => now()]);
        $superseded = $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 300000, vatEnabled: false);
        $superseded->update(['superseded_at' => now()]);

        $response = $this->getJson('/api/v1/sales/invoices/billable-quotations?customer_id='.$customer->id);
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('quotation_id')->all();
        $this->assertSame([$kept->id], $ids);
    }

    public function test_diamond_probashi_tower_fifteen_kw_relationship_zero_vat_case_a_then_post(): void
    {
        [$org, $admin] = $this->seedInvoiceActorWithoutCustomer();

        $customer = \App\Modules\Sales\Models\Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'C-DPT-'.uniqid(),
            'name' => 'Diamond Probashi Tower',
            'phone' => '01700000001',
            'status' => 'active',
            'opening_balance' => 0,
            'currency' => 'BDT',
        ]);

        $otherCustomer = $this->makeCustomer($org->id);
        $otherCustomer->update(['name' => 'Other Customer Ltd']);

        $project = \App\Modules\Projects\Models\Project::query()->create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-15KW-'.uniqid(),
            'name' => '15 KW Rooftop Solar',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => $admin->id,
        ]);

        // Same project name under a different customer must not leak into this customer's billable list.
        \App\Modules\Projects\Models\Project::query()->create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-OTHER-'.uniqid(),
            'name' => '15 KW Rooftop Solar',
            'customer_id' => $otherCustomer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => $admin->id,
        ]);

        $quotation = $this->makeQuotation(
            $org->id,
            $customer->id,
            $admin->id,
            'approved',
            1200000,
            vatEnabled: false,
            projectId: $project->id
        );

        $foundCustomer = \App\Modules\Sales\Models\Customer::query()
            ->whereRaw('LOWER(name) LIKE ?', ['%diamond probashi tower%'])
            ->first();
        $this->assertNotNull($foundCustomer);
        $this->assertSame($customer->id, $foundCustomer->id);

        $foundProject = \App\Modules\Projects\Models\Project::query()
            ->where('customer_id', $customer->id)
            ->whereRaw('LOWER(name) LIKE ?', ['%15 kw rooftop solar%'])
            ->first();
        $this->assertNotNull($foundProject);
        $this->assertSame($project->id, $foundProject->id);

        $billable = $this->getJson('/api/v1/sales/invoices/billable-quotations?customer_id='.$customer->id);
        $billable->assertOk();
        $this->assertSame([$quotation->id], collect($billable->json('data'))->pluck('quotation_id')->all());
        $this->assertStringContainsString('15 KW Rooftop Solar', (string) data_get($billable->json(), 'data.0.label'));

        $overview = app(QuotationBillingService::class)->customerBillingOverview($org->id, $customer->id);
        $this->assertEquals(1200000, $overview['commercial']['unbilled_contract_value']);
        $this->assertEquals(0, $overview['accounting']['accounts_receivable']);
        $this->assertArrayNotHasKey('refunds', $overview['accounting']);

        $invoice = app(InvoiceService::class)->create($org->id, $admin->id, [
            'customer_id' => $customer->id,
            'quotation_id' => $quotation->id,
            'invoice_billing_type' => 'full',
            'invoice_date' => '2026-07-22',
            'vat_pricing_mode' => 'zero',
        ]);

        $this->assertSame('15 KW Rooftop Solar Project', $invoice->lines->first()->description);
        $this->assertEquals(1, (float) $invoice->lines->first()->quantity);
        $this->assertSame('Job', $invoice->lines->first()->unit);
        $this->assertEquals(1200000, (float) $invoice->lines->first()->unit_price);
        $this->assertEquals(0, (float) $invoice->vat_amount);
        $this->assertEquals(1200000, (float) $invoice->total_amount);
        $this->assertNull($invoice->journal_entry_id);
        $this->assertEquals(0, app(QuotationBillingService::class)->customerBillingOverview($org->id, $customer->id)['accounting']['accounts_receivable']);

        $submitted = app(InvoiceService::class)->submit($invoice, $admin->id);
        $this->assertSame('submitted', $submitted->document_status);
        $approved = app(InvoiceService::class)->approve($submitted, $admin->id);
        $this->assertSame('approved', $approved->document_status);
        $this->assertNull($approved->journal_entry_id);

        $posted = app(InvoiceService::class)->postInvoice($approved, $admin->id);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertSame('posted', $posted->document_status);
        $this->assertEquals(1200000, (float) $posted->balance_amount);

        $lines = JournalEntryLine::query()->where('journal_entry_id', $posted->journal_entry_id)->get();
        $this->assertTrue($lines->contains(fn ($l) => (float) $l->debit > 0 && (int) $l->customer_id === $customer->id));
        $this->assertFalse($lines->contains(fn ($l) => str_contains(strtolower((string) $l->description), 'output vat')));
        $this->assertEquals(round($lines->sum('debit'), 4), round($lines->sum('credit'), 4));

        $after = app(QuotationBillingService::class)->customerBillingOverview($org->id, $customer->id);
        $this->assertEquals(1200000, $after['accounting']['posted_invoice_value']);
        $this->assertEquals(1200000, $after['accounting']['accounts_receivable']);
        $this->assertEquals(0, $after['commercial']['unbilled_contract_value']);
    }

    public function test_diagnose_command_accepts_customer_and_project_name_options(): void
    {
        [$org, $admin] = $this->seedInvoiceActorWithoutCustomer();
        $customer = \App\Modules\Sales\Models\Customer::query()->create([
            'organization_id' => $org->id,
            'code' => 'C-DPT2-'.uniqid(),
            'name' => 'Diamond Probashi Tower',
            'phone' => '01700000002',
            'status' => 'active',
            'opening_balance' => 0,
            'currency' => 'BDT',
        ]);
        $project = \App\Modules\Projects\Models\Project::query()->create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-DPT-'.uniqid(),
            'name' => '15 KW Rooftop Solar',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => $admin->id,
        ]);
        $this->makeQuotation($org->id, $customer->id, $admin->id, 'approved', 1200000, vatEnabled: false, projectId: $project->id);

        $this->artisan('invoices:diagnose-quotation-billing', [
            '--customer-name' => 'Diamond Probashi Tower',
            '--project-name' => '15 KW Rooftop Solar',
            '--organization' => $org->id,
        ])->assertSuccessful()
            ->expectsOutputToContain('CLASSIFICATION: Case A')
            ->expectsOutputToContain('Diamond Probashi Tower')
            ->expectsOutputToContain('15 KW Rooftop Solar');
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: \App\Modules\Core\Models\User, 2: \App\Modules\Sales\Models\Customer}
     */
    private function seedInvoiceActor(): array
    {
        [$org, $admin] = $this->seedInvoiceActorWithoutCustomer();
        $customer = $this->makeCustomer($org->id);

        return [$org, $admin, $customer];
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: \App\Modules\Core\Models\User}
     */
    private function seedInvoiceActorWithoutCustomer(): array
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        return [$org, $admin];
    }

    private function makeQuotation(
        int $orgId,
        int $customerId,
        int $userId,
        string $status,
        float $total,
        bool $vatEnabled = true,
        float $vatRate = 15,
        bool $vatInclusive = false,
        ?int $projectId = null
    ): Quotation {
        $subtotal = $vatEnabled
            ? ($vatInclusive ? round($total / (1 + $vatRate / 100), 4) : round($total / (1 + $vatRate / 100), 4))
            : $total;
        // For exclusive: total includes VAT. For tests with vatEnabled false, total = subtotal.
        if ($vatEnabled && ! $vatInclusive) {
            $subtotal = round($total / (1 + $vatRate / 100), 4);
            $vatAmount = round($total - $subtotal, 4);
        } elseif ($vatEnabled && $vatInclusive) {
            $subtotal = round($total / (1 + $vatRate / 100), 4);
            $vatAmount = round($total - $subtotal, 4);
        } else {
            $subtotal = $total;
            $vatAmount = 0;
        }

        return Quotation::query()->create([
            'organization_id' => $orgId,
            'quotation_number' => 'QTN-'.uniqid(),
            'customer_id' => $customerId,
            'project_id' => $projectId,
            'title' => '15 kW Rooftop Solar Project',
            'quotation_date' => '2026-07-01',
            'status' => $status,
            'outcome_status' => $status === 'approved' ? 'sold' : null,
            'approved_at' => $status === 'approved' ? now() : null,
            'approved_by' => $status === 'approved' ? $userId : null,
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'vat_rate' => $vatEnabled ? $vatRate : 0,
            'vat_amount' => $vatAmount,
            'vat_inclusive' => $vatInclusive,
            'vat_enabled' => $vatEnabled,
            'total_amount' => $total,
            'currency' => 'BDT',
            'capacity_kw' => 15,
            'created_by' => $userId,
        ]);
    }
}
