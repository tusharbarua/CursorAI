<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Accounting\Services\SalesReturnService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Accounting\Services\VatRegisterService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\PurchaseReturnService;
use App\Modules\Procurement\Services\VendorBillPaymentService;
use App\Modules\Procurement\Services\VendorBillService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

/**
 * Non-zero end-to-end validation via real report services (not isolated unit assertions only).
 */
class AccountingEndToEndValidationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_representative_postings_reconcile_controls_with_non_zero_balances(): void
    {
        Carbon::setTestNow('2026-06-20 12:00:00');

        try {
            $this->runRepresentativeScenario();
        } finally {
            Carbon::setTestNow();
        }
    }

    protected function runRepresentativeScenario(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProduct($org->id);

        $bankCoa = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $bank = BankAccount::query()->create([
            'organization_id' => $org->id,
            'name' => 'Validation Bank',
            'bank_name' => 'DBBL',
            'account_number' => 'VAL-001',
            'currency' => 'BDT',
            'opening_balance' => 500000,
            'current_balance' => 500000,
            'chart_of_account_id' => $bankCoa->id,
            'account_id' => $bankCoa->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        $taxable = $this->makeInvoice($org->id, $admin->id, $customer->id, 'TAX', 100000, 15000, 'standard');
        app(InvoiceService::class)->postInvoice($taxable, $admin->id);

        $zeroRated = $this->makeInvoice($org->id, $admin->id, $customer->id, 'ZERO', 50000, 0, 'zero_rated');
        app(InvoiceService::class)->postInvoice($zeroRated, $admin->id);

        $posting = app(AccountingPostingService::class);

        $payment = InvoicePayment::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $taxable->id,
            'customer_id' => $customer->id,
            'payment_number' => 'RCP-VAL-1',
            'payment_date' => '2026-06-15',
            'amount' => 60000,
            'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id,
            'received_by' => $admin->id,
        ]);
        $posting->postCustomerReceipt(
            $org->id,
            $admin->id,
            $payment->id,
            $payment->payment_number,
            '2026-06-15',
            60000,
            $bankCoa->id,
            false,
            $customer->id
        );

        $advance = InvoicePayment::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $zeroRated->id,
            'customer_id' => $customer->id,
            'payment_number' => 'ADV-VAL-1',
            'payment_date' => '2026-06-16',
            'amount' => 25000,
            'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id,
            'is_advance' => true,
            'received_by' => $admin->id,
        ]);
        $posting->postCustomerReceipt(
            $org->id,
            $admin->id,
            $advance->id,
            $advance->payment_number,
            '2026-06-16',
            25000,
            $bankCoa->id,
            true,
            $customer->id
        );

        $po = PurchaseOrder::query()->create([
            'organization_id' => $org->id,
            'po_number' => 'PO-VAL-1',
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'order_date' => '2026-06-05',
            'status' => 'approved',
            'subtotal' => 80000,
            'vat_amount' => 0,
            'total_amount' => 80000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);
        PurchaseOrderLine::query()->create([
            'organization_id' => $org->id,
            'purchase_order_id' => $po->id,
            'product_id' => $product->id,
            'description' => 'Panels',
            'quantity' => 8,
            'unit' => 'pcs',
            'unit_price' => 10000,
            'line_total' => 80000,
            'warehouse_id' => $warehouse->id,
            'line_number' => 1,
        ]);
        $grn = app(GrnService::class)->createFromPo($po, $admin->id, ['received_date' => '2026-06-10']);
        $grn = app(GrnService::class)->postGrn($grn, $admin->id);
        $grnItem = $grn->items->first();
        $inventoryBill = app(VendorBillService::class)->createFromGrn($grn, $admin->id, [
            'bill_date' => '2026-06-11',
            'vat_rate' => 15,
            'lines' => [[
                'grn_item_id' => $grnItem->id,
                'product_id' => $product->id,
                'description' => 'Panels billed',
                'quantity' => 8,
                'unit' => 'pcs',
                'unit_price' => 10500,
                'vat_rate' => 15,
            ]],
        ]);
        $inventoryBill = app(VendorBillService::class)->postBill($inventoryBill, $admin->id);

        $expenseBill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-08',
            'vat_rate' => 0,
            'lines' => [['description' => 'Courier', 'quantity' => 1, 'unit_price' => 5000]],
        ]);
        $expenseBill = app(VendorBillService::class)->postBill($expenseBill, $admin->id);

        app(VendorBillPaymentService::class)->recordPayment($inventoryBill, $admin->id, [
            'payment_date' => '2026-06-18',
            'amount' => 40000,
            'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id,
        ]);

        app(StockService::class)->stockOut($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'for_sale' => true,
            'reference_type' => Invoice::class,
            'reference_id' => $taxable->id,
        ]);

        app(SalesReturnService::class)->processReturn($taxable->fresh(), $admin->id, [
            'credit_date' => '2026-06-19',
            'subtotal' => 20000,
            'vat_amount' => 3000,
            'settlement' => SalesReturnService::SETTLEMENT_REDUCE_AR,
        ]);

        app(PurchaseReturnService::class)->processReturn($inventoryBill->fresh(), $admin->id, [
            'return_date' => '2026-06-19',
            'lines' => [['vendor_bill_line_id' => $inventoryBill->lines->first()->id, 'quantity' => 1, 'warehouse_id' => $warehouse->id]],
        ]);

        $asOf = '2026-06-30';
        $ledger = app(GeneralLedgerService::class);
        $tb = $ledger->trialBalance($org->id, $asOf);
        $totalDebit = round($tb->sum('debit'), 4);
        $totalCredit = round($tb->sum('credit'), 4);

        $this->assertGreaterThan(0, $totalDebit);
        $this->assertGreaterThan(0, $totalCredit);
        $this->assertEqualsWithDelta($totalDebit, $totalCredit, 0.01);

        $vat = app(VatRegisterService::class)->liabilitySummary($org->id, ['from' => '2026-06-01', 'to' => $asOf]);
        $this->assertNotEquals(0.0, (float) ($vat['net_liability'] ?? 0));

        $pl = app(FinancialReportService::class)->profitAndLoss($org->id, '2026-06-01', $asOf);
        $bs = app(FinancialReportService::class)->balanceSheet($org->id, $asOf);
        $this->assertGreaterThan(0, abs($pl['net_profit']));
        $this->assertGreaterThan(0, $bs['total_assets']);
        $this->assertGreaterThan(0, $bs['total_liabilities'] + $bs['total_equity']);

        $inventoryControl = app(InventoryControlService::class)->build($org->id, $asOf);
        $tbByAccount = $tb->keyBy('account_id');
        $arAccount = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);
        $apAccount = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $cogsAccount = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_COGS);

        $signed = static function ($row, ChartOfAccount $account): float {
            if (! $row) {
                return (float) $account->current_balance;
            }
            $debit = (float) (is_array($row) ? ($row['debit'] ?? 0) : ($row->debit ?? 0));
            $credit = (float) (is_array($row) ? ($row['credit'] ?? 0) : ($row->credit ?? 0));

            return $account->isDebitNormal()
                ? round($debit - $credit, 4)
                : round($credit - $debit, 4);
        };

        $arControl = $signed($tbByAccount->get($arAccount->id), $arAccount);
        $apControl = $signed($tbByAccount->get($apAccount->id), $apAccount);
        $cogsBalance = $signed($tbByAccount->get($cogsAccount->id), $cogsAccount);

        $supplierLedger = app(SupplierLedgerService::class)->build(
            $supplier,
            '2026-01-01',
            $asOf
        );
        $supplierSubledger = ($supplierLedger['closing_nature'] ?? '') === 'Cr'
            ? round((float) $supplierLedger['closing_balance'], 4)
            : round(-1 * (float) ($supplierLedger['closing_balance'] ?? 0), 4);

        $this->assertEqualsWithDelta(0.0, $inventoryControl['difference'], 0.01, json_encode([
            'gl' => $inventoryControl['gl_balance'],
            'stock' => $inventoryControl['stock_valuation'],
            'diff' => $inventoryControl['difference'],
        ]));
        $this->assertEqualsWithDelta(0.0, $inventoryControl['grni_difference'], 0.01);
        $this->assertEqualsWithDelta(0.0, round($apControl - $supplierSubledger, 4), 0.01);
        $this->assertEmpty($inventoryControl['duplicate_inventory_postings']);
        $this->assertNotEquals(0.0, (float) $inventoryControl['gl_balance']);
        $this->assertNotEquals(0.0, abs((float) $inventoryControl['ppv_balance']));
        $this->assertGreaterThan(0, $apControl);
        $this->assertGreaterThan(0, $arControl);
        $this->assertGreaterThan(0, $cogsBalance);
    }

    protected function makeInvoice(int $orgId, int $userId, int $customerId, string $suffix, float $subtotal, float $vat, string $treatment): Invoice
    {
        $invoice = Invoice::query()->create([
            'organization_id' => $orgId,
            'invoice_number' => 'INV-VAL-'.$suffix,
            'invoice_type' => 'standard',
            'customer_id' => $customerId,
            'invoice_date' => '2026-06-10',
            'due_date' => '2026-06-30',
            'status' => 'draft',
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'vat_amount' => $vat,
            'total_amount' => $subtotal + $vat,
            'balance_amount' => $subtotal + $vat,
            'currency' => 'BDT',
            'tax_treatment' => $treatment,
            'created_by' => $userId,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $orgId,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Validation line',
            'quantity' => 1,
            'unit' => 'lot',
            'unit_price' => $subtotal,
            'line_total' => $subtotal,
            'vat_amount' => $vat,
        ]);

        return $invoice;
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedProduct(int $orgId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-VAL',
            'name' => 'Validation',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-VAL',
            'name' => 'Validation Product',
            'unit' => 'pcs',
            'standard_cost' => 10000,
            'is_active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'organization_id' => $orgId,
            'code' => 'WH-VAL',
            'name' => 'Validation WH',
            'type' => 'main',
            'is_active' => true,
        ]);

        return [$product, $warehouse];
    }
}
