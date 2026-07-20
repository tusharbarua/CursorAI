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
}
