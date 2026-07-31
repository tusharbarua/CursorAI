<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingIdempotencyAndConcurrencyTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_double_post_sales_invoice_creates_one_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $posting = app(AccountingPostingService::class);

        $first = $posting->postSalesInvoice($org->id, $admin->id, 501, 'INV-IDEM-1', '2026-06-01', 10000, 0, 'zero_rated', $customer->id);
        $second = $posting->postSalesInvoice($org->id, $admin->id, 501, 'INV-IDEM-1', '2026-06-01', 10000, 0, 'zero_rated', $customer->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "invoice:{$org->id}:501:post")->count());
    }

    public function test_double_post_customer_receipt_creates_one_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $posting = app(AccountingPostingService::class);

        $first = $posting->postCustomerReceipt($org->id, $admin->id, 502, 'RCP-IDEM-1', '2026-06-02', 5000, $bank->id, false, $customer->id);
        $second = $posting->postCustomerReceipt($org->id, $admin->id, 502, 'RCP-IDEM-1', '2026-06-02', 5000, $bank->id, false, $customer->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "invoice_payment:{$org->id}:502:post")->count());
    }

    public function test_double_post_vendor_bill_creates_one_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $posting = app(AccountingPostingService::class);

        $first = $posting->postVendorBill($org->id, $admin->id, 503, 'VB-IDEM-1', '2026-06-03', 8000, 0, false, $supplier->id);
        $second = $posting->postVendorBill($org->id, $admin->id, 503, 'VB-IDEM-1', '2026-06-03', 8000, 0, false, $supplier->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "vendor_bill:{$org->id}:503:post")->count());
    }

    public function test_double_post_supplier_payment_creates_one_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $bank = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $posting = app(AccountingPostingService::class);

        $first = $posting->postSupplierPayment($org->id, $admin->id, 504, 'PMT-IDEM-1', '2026-06-04', 3000, $bank->id, false, $supplier->id);
        $second = $posting->postSupplierPayment($org->id, $admin->id, 504, 'PMT-IDEM-1', '2026-06-04', 3000, $bank->id, false, $supplier->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "vendor_payment:{$org->id}:504:post")->count());
    }

    public function test_double_post_cogs_creates_one_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $posting = app(AccountingPostingService::class);

        $first = $posting->postCogs($org->id, $admin->id, 'stock_movement', 505, 'COGS-505', '2026-06-05', 1200);
        $second = $posting->postCogs($org->id, $admin->id, 'stock_movement', 505, 'COGS-505', '2026-06-05', 1200);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "cogs:{$org->id}:stock_movement:505")->count());
    }

    public function test_double_post_direct_expense_creates_one_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $mappings = app(AccountMappingService::class);
        $expense = $mappings->require($org->id, AccountMapping::KEY_OPERATING_EXPENSES);
        $cash = $mappings->require($org->id, AccountMapping::KEY_DEFAULT_CASH);
        $posting = app(AccountingPostingService::class);

        $first = $posting->postDirectExpense(
            $org->id,
            $admin->id,
            'project_expense',
            506,
            'PE-506',
            '2026-06-06',
            2500,
            $expense->id,
            $cash->id
        );
        $second = $posting->postDirectExpense(
            $org->id,
            $admin->id,
            'project_expense',
            506,
            'PE-506',
            '2026-06-06',
            2500,
            $expense->id,
            $cash->id
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "expense:{$org->id}:project_expense:506")->count());
    }

    public function test_sequential_posts_inside_transaction_remain_idempotent(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $posting = app(AccountingPostingService::class);

        [$first, $second] = DB::transaction(function () use ($posting, $org, $admin, $customer) {
            $a = $posting->postSalesInvoice($org->id, $admin->id, 507, 'INV-CONC-1', '2026-06-07', 9000, 0, 'zero_rated', $customer->id);
            $b = $posting->postSalesInvoice($org->id, $admin->id, 507, 'INV-CONC-1', '2026-06-07', 9000, 0, 'zero_rated', $customer->id);

            return [$a, $b];
        });

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "invoice:{$org->id}:507:post")->count());
    }

    public function test_concurrent_allocation_only_one_succeeds_without_negative_advance(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $receipts = app(\App\Modules\Accounting\Services\CustomerReceiptService::class);
        $invoiceService = app(\App\Modules\Sales\Services\InvoiceService::class);

        $advance = $receipts->recordAdvance($customer, $admin->id, [
            'amount' => 10000,
            'payment_method' => 'bank_transfer',
            'payment_date' => '2026-06-08',
            'deposit_account_id' => $bank->id,
        ]);

        $invoice = $invoiceService->postInvoice(
            \App\Modules\Sales\Models\Invoice::query()->create([
                'organization_id' => $org->id,
                'invoice_number' => 'INV-CONC-ALLOC',
                'invoice_type' => 'standard',
                'customer_id' => $customer->id,
                'invoice_date' => '2026-06-08',
                'due_date' => '2026-06-30',
                'status' => 'draft',
                'subtotal' => 10000,
                'discount_amount' => 0,
                'vat_amount' => 0,
                'total_amount' => 10000,
                'balance_amount' => 10000,
                'currency' => 'BDT',
                'tax_treatment' => 'zero_rated',
                'created_by' => $admin->id,
            ]),
            $admin->id
        );

        $ok = 0;
        $fail = 0;
        for ($i = 0; $i < 2; $i++) {
            try {
                $receipts->allocateAdvance($advance, $invoice, $admin->id, [
                    'amount' => 10000,
                    'allocation_date' => '2026-06-09',
                    'client_request_id' => 'conc-alloc-'.$i,
                ]);
                $ok++;
            } catch (\InvalidArgumentException) {
                $fail++;
            }
        }

        $this->assertSame(1, $ok);
        $this->assertSame(1, $fail);
        $advance->refresh();
        $this->assertGreaterThanOrEqual(0.0, (float) $advance->unallocated_amount);
        $this->assertEqualsWithDelta(0.0, (float) $advance->unallocated_amount, 0.01);
    }

    public function test_concurrent_receipt_reverse_is_idempotent_safe(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $receipts = app(\App\Modules\Accounting\Services\CustomerReceiptService::class);

        $advance = $receipts->recordAdvance($customer, $admin->id, [
            'amount' => 7500,
            'payment_method' => 'cash',
            'payment_date' => '2026-06-10',
            'deposit_account_id' => $bank->id,
        ]);

        $ok = 0;
        $fail = 0;
        for ($i = 0; $i < 2; $i++) {
            try {
                $receipts->reverseReceipt($advance, $admin->id, [
                    'reason' => 'Concurrent reverse attempt '.($i + 1),
                ]);
                $ok++;
            } catch (\InvalidArgumentException) {
                $fail++;
            }
        }

        $this->assertSame(1, $ok);
        $this->assertSame(1, $fail);
        $advance->refresh();
        $this->assertNotNull($advance->reversed_at);
        $this->assertSame(1, JournalEntry::query()->where('reference_type', JournalEntry::class)
            ->where('reference_id', $advance->journal_entry_id)->count());
    }
}
