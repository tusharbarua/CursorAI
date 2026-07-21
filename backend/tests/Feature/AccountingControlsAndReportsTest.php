<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingControlsAndReportsTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_trial_balance_debits_equal_credits_after_invoice_and_receipt(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $posting = app(AccountingPostingService::class);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-TB-1',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-01',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'document_status' => 'posted',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'balance_amount' => 100000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $posting->postSalesInvoice(
            $org->id,
            $admin->id,
            $invoice->id,
            $invoice->invoice_number,
            '2026-06-01',
            100000,
            0,
            'zero_rated',
            $customer->id
        );

        $payment = InvoicePayment::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $invoice->id,
            'payment_number' => 'RCP-TB-1',
            'payment_date' => '2026-06-10',
            'amount' => 40000,
            'payment_method' => 'bank_transfer',
            'received_by' => $admin->id,
        ]);

        $posting->postCustomerReceipt(
            $org->id,
            $admin->id,
            $payment->id,
            $payment->payment_number,
            '2026-06-10',
            40000,
            $bank->id,
            false,
            $customer->id
        );

        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, '2026-06-30');
        $totalDebit = round((float) $tb->sum('debit'), 4);
        $totalCredit = round((float) $tb->sum('credit'), 4);

        $this->assertGreaterThan(0, $totalDebit);
        $this->assertEquals($totalDebit, $totalCredit);
    }

    public function test_ar_control_matches_customer_subledger_closing(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $posting = app(AccountingPostingService::class);
        $ar = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-AR-CTRL',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'document_status' => 'posted',
            'subtotal' => 75000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 75000,
            'paid_amount' => 0,
            'balance_amount' => 75000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $posting->postSalesInvoice(
            $org->id,
            $admin->id,
            $invoice->id,
            $invoice->invoice_number,
            '2026-06-05',
            75000,
            0,
            'zero_rated',
            $customer->id
        );

        $this->assertSame('1200', $ar->code);

        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, '2026-06-30')->keyBy('account_id');
        $arRow = $tb->get($ar->id);
        $glAr = round((float) $arRow['debit'] - (float) $arRow['credit'], 4);

        $ledger = app(CustomerLedgerService::class)->build($customer, '2026-01-01', '2026-06-30');
        $subledger = $ledger['closing_nature'] === 'Dr' ? (float) $ledger['closing_balance'] : 0.0;

        $this->assertEquals(75000.0, $glAr);
        $this->assertEquals(75000.0, $subledger);
        $this->assertEquals($glAr, $subledger);
    }

    public function test_ap_control_matches_supplier_subledger_closing(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $posting = app(AccountingPostingService::class);
        $ap = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);

        $bill = VendorBill::query()->create([
            'organization_id' => $org->id,
            'bill_number' => 'VB-AP-CTRL',
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'posted',
            'subtotal' => 55000,
            'vat_amount' => 0,
            'total_amount' => 55000,
            'paid_amount' => 0,
            'balance_amount' => 55000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $posting->postVendorBill(
            $org->id,
            $admin->id,
            $bill->id,
            $bill->bill_number,
            '2026-06-05',
            55000,
            0,
            false,
            $supplier->id
        );

        $this->assertSame('2100', $ap->code);

        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, '2026-06-30')->keyBy('account_id');
        $apRow = $tb->get($ap->id);
        $glAp = round((float) $apRow['credit'] - (float) $apRow['debit'], 4);

        $ledger = app(SupplierLedgerService::class)->build($supplier, '2026-01-01', '2026-06-30');
        $subledger = $ledger['closing_nature'] === 'Cr' ? (float) $ledger['closing_balance'] : 0.0;

        $this->assertEquals(55000.0, $glAp);
        $this->assertEquals(55000.0, $subledger);
        $this->assertEquals($glAp, $subledger);
    }

    public function test_profit_and_loss_and_balance_sheet_return_numeric_totals(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        app(AccountingPostingService::class)->postSalesInvoice(
            $org->id,
            $admin->id,
            8801,
            'INV-PL-1',
            '2026-06-08',
            200000,
            0,
            'zero_rated',
            $customer->id
        );

        $reports = app(FinancialReportService::class);
        $pl = $reports->profitAndLoss($org->id, '2026-06-01', '2026-06-30');
        $bs = $reports->balanceSheet($org->id, '2026-06-30');

        $this->assertIsArray($pl['income']);
        $this->assertIsArray($pl['expense']);
        $this->assertIsNumeric($pl['total_income']);
        $this->assertIsNumeric($pl['total_expense']);
        $this->assertIsNumeric($pl['net_profit']);
        $this->assertEquals(200000.0, (float) $pl['total_income']);

        $this->assertIsArray($bs['assets']);
        $this->assertIsArray($bs['liabilities']);
        $this->assertIsArray($bs['equity']);
        $this->assertIsNumeric($bs['total_assets']);
        $this->assertIsNumeric($bs['total_liabilities']);
        $this->assertIsNumeric($bs['total_equity']);
        $this->assertGreaterThan(0, (float) $bs['total_assets']);
    }

    public function test_cash_flow_returns_opening_closing_and_net_change(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $bank = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $posting = app(AccountingPostingService::class);

        $posting->postSalesInvoice(
            $org->id,
            $admin->id,
            8802,
            'INV-CF-1',
            '2026-06-01',
            50000,
            0,
            'zero_rated',
            $customer->id
        );

        $posting->postCustomerReceipt(
            $org->id,
            $admin->id,
            8803,
            'RCP-CF-1',
            '2026-06-15',
            50000,
            $bank->id,
            false,
            $customer->id
        );

        $cf = app(FinancialReportService::class)->cashFlow($org->id, '2026-06-01', '2026-06-30');

        $this->assertArrayHasKey('opening_cash', $cf);
        $this->assertArrayHasKey('closing_cash', $cf);
        $this->assertArrayHasKey('net_change', $cf);
        $this->assertIsNumeric($cf['opening_cash']);
        $this->assertIsNumeric($cf['closing_cash']);
        $this->assertIsNumeric($cf['net_change']);
        $this->assertEquals(
            round((float) $cf['closing_cash'] - (float) $cf['opening_cash'], 4),
            (float) $cf['net_change']
        );
        $this->assertEquals(50000.0, (float) $cf['net_change']);
    }

    public function test_control_ar_ap_report_endpoint_returns_zero_difference(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $supplier = $this->makeSupplier($org->id);
        $posting = app(AccountingPostingService::class);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-CTRL-API',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-03',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'document_status' => 'posted',
            'subtotal' => 30000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 30000,
            'paid_amount' => 0,
            'balance_amount' => 30000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $posting->postSalesInvoice(
            $org->id,
            $admin->id,
            $invoice->id,
            $invoice->invoice_number,
            '2026-06-03',
            30000,
            0,
            'zero_rated',
            $customer->id
        );

        $bill = VendorBill::query()->create([
            'organization_id' => $org->id,
            'bill_number' => 'VB-CTRL-API',
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-04',
            'due_date' => '2026-06-30',
            'status' => 'posted',
            'subtotal' => 18000,
            'vat_amount' => 0,
            'total_amount' => 18000,
            'paid_amount' => 0,
            'balance_amount' => 18000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $posting->postVendorBill(
            $org->id,
            $admin->id,
            $bill->id,
            $bill->bill_number,
            '2026-06-04',
            18000,
            0,
            false,
            $supplier->id
        );

        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $response = $this->getJson('/api/v1/accounting/reports/control-ar-ap?as_of=2026-06-30');
        $response->assertOk();

        $data = $response->json('data');
        $this->assertEquals(30000.0, (float) $data['accounts_receivable']['gl_balance']);
        $this->assertEquals(30000.0, (float) $data['accounts_receivable']['subledger_balance']);
        $this->assertEquals(0.0, (float) $data['accounts_receivable']['difference']);
        $this->assertEquals(18000.0, (float) $data['accounts_payable']['gl_balance']);
        $this->assertEquals(18000.0, (float) $data['accounts_payable']['subledger_balance']);
        $this->assertEquals(0.0, (float) $data['accounts_payable']['difference']);
        $this->assertSame('1200', $data['accounts_receivable']['account']['code']);
    }
}
