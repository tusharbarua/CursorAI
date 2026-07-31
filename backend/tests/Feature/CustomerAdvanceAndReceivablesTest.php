<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\CustomerReceiptService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\InvoicePdfService;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\Support\ExtractsPdfText;
use Tests\TestCase;

class CustomerAdvanceAndReceivablesTest extends TestCase
{
    use ExtractsPdfText;
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_diamond_probashi_advance_then_allocate_partially_pays_invoice(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $customer->update(['name' => 'Diamond Probashi']);
        $bank = $this->bankCoa($org->id);

        $advanceResponse = $this->postJson('/api/v1/accounting/customer-receipts', [
            'customer_id' => $customer->id,
            'receipt_type' => 'customer_advance',
            'deposit_account_id' => $bank->id,
            'amount' => 1000000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-01',
            'reference_no' => 'DP-ADV-1',
            'client_request_id' => 'dp-advance-1',
        ]);
        $advanceResponse->assertCreated();
        $advanceId = (int) $advanceResponse->json('data.id');

        $advance = InvoicePayment::query()->findOrFail($advanceId);
        $this->assertTrue($advance->is_advance);
        $this->assertNull($advance->invoice_id);
        $this->assertEqualsWithDelta(1000000.0, (float) $advance->unallocated_amount, 0.01);
        $this->assertJournalShape($advance->journal_entry_id, $bank->id, AccountMapping::KEY_CUSTOMER_ADVANCES, $org->id);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 1528000, 0);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);
        $this->assertSame('unpaid', $posted->status);
        $this->assertEqualsWithDelta(1528000.0, (float) $posted->total_amount, 0.01);
        $this->assertEqualsWithDelta(1528000.0, (float) $posted->balance_amount, 0.01);

        $allocate = $this->postJson("/api/v1/accounting/customer-advances/{$advanceId}/allocate", [
            'invoice_id' => $posted->id,
            'amount' => 1000000,
            'allocation_date' => '2026-07-10',
            'client_request_id' => 'dp-alloc-1',
        ]);
        $allocate->assertOk();

        $posted->refresh();
        $advance->refresh();

        $this->assertEqualsWithDelta(1528000.0, (float) $posted->total_amount, 0.01);
        $this->assertEqualsWithDelta(1000000.0, (float) $posted->paid_amount, 0.01);
        $this->assertEqualsWithDelta(528000.0, (float) $posted->balance_amount, 0.01);
        $this->assertSame('partial', $posted->status);
        $this->assertSame('partially_paid', $posted->payment_status);
        $this->assertEqualsWithDelta(0.0, (float) $advance->unallocated_amount, 0.01);

        $settlement = InvoicePayment::query()->findOrFail((int) $allocate->json('data.id'));
        $this->assertTrue($settlement->allocated_from_advance);
        $this->assertSame($advanceId, (int) $settlement->parent_payment_id);
        $this->assertJournalShape(
            $settlement->journal_entry_id,
            AccountMapping::KEY_CUSTOMER_ADVANCES,
            AccountMapping::KEY_ACCOUNTS_RECEIVABLE,
            $org->id,
            true
        );
    }

    public function test_direct_partial_invoice_payment_credits_ar(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $invoice = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 200000, 0),
            $admin->id
        );

        $response = $this->postJson('/api/v1/accounting/customer-receipts', [
            'customer_id' => $customer->id,
            'receipt_type' => 'invoice_payment',
            'invoice_id' => $invoice->id,
            'deposit_account_id' => $bank->id,
            'amount' => 75000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-12',
        ]);
        $response->assertCreated();

        $invoice->refresh();
        $this->assertEqualsWithDelta(75000.0, (float) $invoice->paid_amount, 0.01);
        $this->assertEqualsWithDelta(125000.0, (float) $invoice->balance_amount, 0.01);
        $this->assertSame('partial', $invoice->status);

        $payment = InvoicePayment::query()->findOrFail((int) $response->json('data.id'));
        $this->assertJournalShape($payment->journal_entry_id, $bank->id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE, $org->id);
    }

    public function test_cannot_pay_draft_invoice_directly(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);
        $draft = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 50000, 0);

        $response = $this->postJson('/api/v1/accounting/customer-receipts', [
            'customer_id' => $customer->id,
            'receipt_type' => 'invoice_payment',
            'invoice_id' => $draft->id,
            'deposit_account_id' => $bank->id,
            'amount' => 10000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-12',
        ]);

        $response->assertStatus(422);
        $blob = strtolower(json_encode([
            'message' => $response->json('message'),
            'errors' => $response->json('errors'),
        ]));
        $this->assertTrue(
            str_contains($blob, 'customer advance') || str_contains($blob, 'draft'),
            'Expected draft/unposted invoice rejection mentioning Customer Advance or Draft'
        );    }

    public function test_receivables_filters_exclude_quotation_only_customers_from_open_active(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $quoteOnly = $this->makeCustomer($org->id);
        $quoteOnly->update(['name' => 'Quote Only Customer']);
        $arCustomer = $this->makeCustomer($org->id);
        $arCustomer->update(['name' => 'Posted AR Customer']);

        Quotation::query()->create([
            'organization_id' => $org->id,
            'quotation_number' => 'QTN-'.uniqid(),
            'customer_id' => $quoteOnly->id,
            'title' => 'Sold but unbilled',
            'quotation_date' => '2026-07-01',
            'status' => 'approved',
            'outcome_status' => 'sold',
            'subtotal' => 500000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 500000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $posted = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $arCustomer->id, 100000, 0),
            $admin->id
        );
        $this->assertNotNull($posted->journal_entry_id);

        $open = $this->getJson('/api/v1/accounting/customers?filter=open_active');
        $open->assertOk();
        $openIds = collect($open->json('data.rows'))->pluck('id')->all();
        $this->assertContains($arCustomer->id, $openIds);
        $this->assertNotContains($quoteOnly->id, $openIds);

        $pending = $this->getJson('/api/v1/accounting/customers?filter=pending_billing');
        $pending->assertOk();
        $pendingIds = collect($pending->json('data.rows'))->pluck('id')->all();
        $this->assertContains($quoteOnly->id, $pendingIds);

        $dashboard = $this->getJson('/api/v1/accounting/dashboard');
        $dashboard->assertOk();
        $this->assertGreaterThanOrEqual(1, (int) $dashboard->json('data.pending_billing'));
        $cardKeys = collect($dashboard->json('data.cards'))->pluck('key')->all();
        $this->assertContains('pending_billing', $cardKeys);
        $this->assertContains('ar_total', $cardKeys);
    }

    public function test_manual_journal_requires_customer_on_ar_lines(): void
    {
        $org = $this->seedAccountingOrg();
        $this->actingAsRole('accounts', $org, true);
        $bank = $this->bankCoa($org->id);
        $ar = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);

        $response = $this->postJson('/api/v1/accounting/journal-entries', [
            'entry_date' => '2026-07-15',
            'narration' => 'Manual AR without customer',
            'lines' => [
                ['account_id' => $bank->id, 'debit' => 1000, 'credit' => 0],
                ['account_id' => $ar->id, 'debit' => 0, 'credit' => 1000],
            ],
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Customer is required', (string) $response->json('message'));
    }

    public function test_advance_receipt_pdf_works_without_invoice(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $payment = app(CustomerReceiptService::class)->recordAdvance($customer, $admin->id, [
            'amount' => 25000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-02',
            'deposit_account_id' => $bank->id,
        ]);

        $pdf = app(InvoicePdfService::class)->generateReceipt($payment)->output();
        $this->assertPdfValid($pdf);
        $text = $this->extractPdfText($pdf);
        $this->assertStringContainsString('Customer Advance', $text);
        $this->assertStringContainsString('BDT', $text);
        $this->assertStringNotContainsString('৳', $text);

        $http = $this->get("/api/v1/accounting/customer-receipts/{$payment->id}/pdf");
        $http->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $http->headers->get('content-type'));
    }

    public function test_invoice_pdf_shows_total_payment_applied_and_balance_due(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $invoice = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 100000, 0),
            $admin->id
        );

        app(CustomerReceiptService::class)->recordInvoicePayment($invoice, $admin->id, [
            'amount' => 40000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-18',
            'deposit_account_id' => $bank->id,
        ]);

        $invoice->refresh();
        $pdf = app(InvoicePdfService::class)->output($invoice);
        $this->assertPdfValid($pdf);
        $text = $this->extractPdfText($pdf);
        $this->assertStringContainsString('SALES INVOICE', $text);
        $this->assertStringContainsString('Invoice Total', $text);
        $this->assertTrue(
            str_contains($text, 'Payment Received') || str_contains($text, 'Advance / Payment Applied') || str_contains($text, 'Customer Advance Applied'),
            'Expected payment applied label in PDF'
        );
        $this->assertStringContainsString('Balance Due', $text);
        $this->assertStringContainsString('BDT', $text);
        $this->assertEqualsWithDelta(100000.0, (float) $invoice->total_amount, 0.01);

        $routePdf = $this->get("/api/v1/sales/invoices/{$invoice->id}/pdf");
        $routePdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $routePdf->headers->get('content-type'));
        $routeText = $this->extractPdfText($routePdf->getContent());
        $this->assertStringContainsString('SALES INVOICE', $routeText);
        $this->assertStringContainsString('Balance Due', $routeText);
    }

    public function test_invoice_pdf_cache_invalidates_after_payment(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $invoice = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 80000, 0),
            $admin->id
        );

        $key = InvoicePdfService::cacheKey($invoice);
        \Illuminate\Support\Facades\Cache::put($key, base64_encode('stale-pdf'), 3600);
        $this->assertTrue(\Illuminate\Support\Facades\Cache::has($key));

        app(CustomerReceiptService::class)->recordInvoicePayment($invoice, $admin->id, [
            'amount' => 20000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-19',
            'deposit_account_id' => $bank->id,
        ]);

        $this->assertFalse(\Illuminate\Support\Facades\Cache::has($key));
    }

    public function test_unallocated_advances_list_and_idempotent_replay(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $payload = [
            'customer_id' => $customer->id,
            'receipt_type' => 'customer_advance',
            'deposit_account_id' => $bank->id,
            'amount' => 15000,
            'payment_method' => 'cash',
            'payment_date' => '2026-07-03',
            'client_request_id' => 'idem-adv-1',
        ];

        $first = $this->postJson('/api/v1/accounting/customer-receipts', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/accounting/customer-receipts', $payload)->assertCreated();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));

        $list = $this->getJson('/api/v1/accounting/customer-advances?customer_id='.$customer->id);
        $list->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertEqualsWithDelta(15000.0, (float) $list->json('data.0.unallocated_amount'), 0.01);
    }

    public function test_receipt_and_allocation_reversals_restore_balances(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $advance = app(CustomerReceiptService::class)->recordAdvance($customer, $admin->id, [
            'amount' => 1000000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-01',
            'deposit_account_id' => $bank->id,
        ]);

        $invoice = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 1528000, 0),
            $admin->id
        );

        $settlement = app(CustomerReceiptService::class)->allocateAdvance($advance, $invoice, $admin->id, [
            'amount' => 1000000,
            'allocation_date' => '2026-07-10',
        ]);

        $invoice->refresh();
        $this->assertEqualsWithDelta(528000.0, (float) $invoice->balance_amount, 0.01);

        $reversedAlloc = $this->postJson("/api/v1/accounting/customer-advances/{$settlement->id}/reverse", [
            'reason' => 'Incorrect allocation amount',
        ]);
        $reversedAlloc->assertOk();
        $this->assertNotNull($reversedAlloc->json('data.reversed_at'));

        $invoice->refresh();
        $advance->refresh();
        $this->assertEqualsWithDelta(1528000.0, (float) $invoice->balance_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->paid_amount, 0.01);
        $this->assertEqualsWithDelta(1000000.0, (float) $advance->unallocated_amount, 0.01);

        $double = $this->postJson("/api/v1/accounting/customer-advances/{$settlement->id}/reverse", [
            'reason' => 'Second attempt must fail',
        ]);
        $double->assertStatus(422);

        $reversedReceipt = $this->postJson("/api/v1/accounting/customer-receipts/{$advance->id}/reverse", [
            'reason' => 'Bank receipt entered in error',
        ]);
        $reversedReceipt->assertOk();
        $advance->refresh();
        $this->assertNotNull($advance->reversed_at);
        $this->assertNotNull($advance->reversal_journal_entry_id);
        $this->assertEqualsWithDelta(0.0, (float) $advance->unallocated_amount, 0.01);
    }

    public function test_over_allocation_and_cross_customer_rejected(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customerA = $this->makeCustomer($org->id);
        $customerB = $this->makeCustomer($org->id);
        $bank = $this->bankCoa($org->id);

        $advance = app(CustomerReceiptService::class)->recordAdvance($customerA, $admin->id, [
            'amount' => 50000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-07-01',
            'deposit_account_id' => $bank->id,
        ]);

        $invoiceB = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $customerB->id, 80000, 0),
            $admin->id
        );

        $cross = $this->postJson("/api/v1/accounting/customer-advances/{$advance->id}/allocate", [
            'invoice_id' => $invoiceB->id,
            'amount' => 10000,
        ]);
        $cross->assertStatus(422);

        $invoiceA = app(InvoiceService::class)->postInvoice(
            $this->makeDraftInvoice($org->id, $admin->id, $customerA->id, 40000, 0),
            $admin->id
        );

        $over = $this->postJson("/api/v1/accounting/customer-advances/{$advance->id}/allocate", [
            'invoice_id' => $invoiceA->id,
            'amount' => 50001,
        ]);
        $over->assertStatus(422);
    }

    public function test_receipt_permission_matrix_for_roles(): void
    {
        $org = $this->seedAccountingOrg();
        $bank = $this->bankCoa($org->id);
        $customer = $this->makeCustomer($org->id);

        $this->actingAsRole('hr', $org, true);
        $this->postJson('/api/v1/accounting/customer-receipts', [
            'customer_id' => $customer->id,
            'receipt_type' => 'customer_advance',
            'deposit_account_id' => $bank->id,
            'amount' => 1000,
            'payment_method' => 'cash',
            'payment_date' => '2026-07-01',
        ])->assertForbidden();

        $this->actingAsRole('accounts', $org, true);
        $created = $this->postJson('/api/v1/accounting/customer-receipts', [
            'customer_id' => $customer->id,
            'receipt_type' => 'customer_advance',
            'deposit_account_id' => $bank->id,
            'amount' => 1000,
            'payment_method' => 'cash',
            'payment_date' => '2026-07-01',
            'client_request_id' => 'perm-adv-1',
        ]);
        $created->assertCreated();

        $this->actingAsRole('director', $org, true);
        $this->postJson('/api/v1/accounting/customer-receipts/'.$created->json('data.id').'/reverse', [
            'reason' => 'Director reversal of test receipt',
        ])->assertOk();
    }

    protected function bankCoa(int $orgId): ChartOfAccount
    {
        return app(AccountMappingService::class)->require($orgId, AccountMapping::KEY_DEFAULT_BANK);
    }

    protected function makeDraftInvoice(int $orgId, int $userId, int $customerId, float $subtotal, float $vat): Invoice
    {
        $invoice = Invoice::query()->create([
            'organization_id' => $orgId,
            'invoice_number' => 'INV-'.uniqid(),
            'invoice_type' => 'standard',
            'customer_id' => $customerId,
            'invoice_date' => '2026-07-05',
            'due_date' => '2026-07-30',
            'status' => 'draft',
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'vat_amount' => $vat,
            'total_amount' => $subtotal + $vat,
            'balance_amount' => $subtotal + $vat,
            'currency' => 'BDT',
            'tax_treatment' => $vat > 0 ? 'standard' : 'zero_rated',
            'created_by' => $userId,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $orgId,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Solar supply',
            'quantity' => 1,
            'unit' => 'lot',
            'unit_price' => $subtotal,
            'line_total' => $subtotal,
            'vat_amount' => $vat,
        ]);

        return $invoice;
    }

    protected function assertJournalShape(
        ?int $journalEntryId,
        int|string $debitAccount,
        int|string $creditAccount,
        int $orgId,
        bool $keysAreMappings = false
    ): void {
        $this->assertNotNull($journalEntryId);
        $lines = JournalEntryLine::query()
            ->where('journal_entry_id', $journalEntryId)
            ->orderBy('line_number')
            ->get();
        $this->assertGreaterThanOrEqual(2, $lines->count());

        $debit = $lines->first(fn ($l) => (float) $l->debit > 0);
        $credit = $lines->first(fn ($l) => (float) $l->credit > 0);
        $this->assertNotNull($debit);
        $this->assertNotNull($credit);

        $expectedDebit = is_int($debitAccount)
            ? $debitAccount
            : app(AccountMappingService::class)->require($orgId, $debitAccount)->id;
        $expectedCredit = is_int($creditAccount)
            ? $creditAccount
            : app(AccountMappingService::class)->require($orgId, $creditAccount)->id;

        if ($keysAreMappings) {
            $expectedDebit = app(AccountMappingService::class)->require($orgId, (string) $debitAccount)->id;
            $expectedCredit = app(AccountMappingService::class)->require($orgId, (string) $creditAccount)->id;
        }

        $this->assertSame($expectedDebit, (int) $debit->account_id);
        $this->assertSame($expectedCredit, (int) $credit->account_id);
    }
}
