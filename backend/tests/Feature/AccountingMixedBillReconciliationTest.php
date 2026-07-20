<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Accounting\Services\SalesReturnService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\PurchaseReturnService;
use App\Modules\Procurement\Services\VendorBillPaymentService;
use App\Modules\Procurement\Services\VendorBillService;
use App\Modules\Procurement\Support\VendorBillLineType;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingMixedBillReconciliationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_mixed_grn_expense_returns_and_sales_reconcile_to_zero_differences(): void
    {
        Carbon::setTestNow('2026-06-20 12:00:00');

        try {
            $this->runScenario();
        } finally {
            Carbon::setTestNow();
        }
    }

    protected function runScenario(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProduct($org->id);

        $bankCoa = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $bank = BankAccount::query()->create([
            'organization_id' => $org->id,
            'name' => 'Mixed Bank',
            'bank_name' => 'DBBL',
            'account_number' => 'MIX-001',
            'currency' => 'BDT',
            'opening_balance' => 200000,
            'current_balance' => 200000,
            'chart_of_account_id' => $bankCoa->id,
            'account_id' => $bankCoa->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        $grnA = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 6, 1000, 'PO-A');
        $grnB = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 4, 1000, 'PO-B');

        $partial = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-11',
            'vat_rate' => 0,
            'lines' => [[
                'grn_item_id' => $grnA->items->first()->id,
                'product_id' => $product->id,
                'description' => 'Partial A',
                'quantity' => 2,
                'unit_price' => 1000,
            ]],
        ]);
        app(VendorBillService::class)->postBill($partial, $admin->id);

        $mixed = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-12',
            'vat_rate' => 15,
            'lines' => [
                [
                    'grn_item_id' => $grnA->fresh()->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'Rest A',
                    'quantity' => 4,
                    'unit_price' => 1050,
                    'vat_rate' => 15,
                ],
                [
                    'grn_item_id' => $grnB->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'All B',
                    'quantity' => 4,
                    'unit_price' => 1000,
                    'vat_rate' => 15,
                ],
                [
                    'description' => 'Logistics',
                    'quantity' => 1,
                    'unit_price' => 1500,
                    'vat_rate' => 0,
                    'line_type' => VendorBillLineType::DIRECT_EXPENSE,
                ],
            ],
        ]);
        $mixed = app(VendorBillService::class)->postBill($mixed, $admin->id);

        app(VendorBillPaymentService::class)->recordPayment($mixed, $admin->id, [
            'payment_date' => '2026-06-18',
            'amount' => 5000,
            'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id,
        ]);

        app(PurchaseReturnService::class)->processReturn($mixed->fresh(), $admin->id, [
            'return_date' => '2026-06-19',
            'lines' => [[
                'vendor_bill_line_id' => $mixed->lines->firstWhere('grn_item_id', $grnB->items->first()->id)->id,
                'quantity' => 1,
                'warehouse_id' => $warehouse->id,
            ]],
        ]);

        app(StockService::class)->stockOut($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'for_sale' => true,
            'reference_type' => Invoice::class,
            'reference_id' => 1,
        ]);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-MIX-1',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-15',
            'due_date' => '2026-06-30',
            'status' => 'draft',
            'subtotal' => 30000,
            'discount_amount' => 0,
            'vat_amount' => 4500,
            'total_amount' => 34500,
            'balance_amount' => 34500,
            'currency' => 'BDT',
            'tax_treatment' => 'standard',
            'created_by' => $admin->id,
        ]);
        InvoiceLine::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Sale',
            'quantity' => 1,
            'unit' => 'lot',
            'unit_price' => 30000,
            'line_total' => 30000,
            'vat_amount' => 4500,
        ]);
        app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        app(SalesReturnService::class)->processReturn($invoice->fresh(), $admin->id, [
            'credit_date' => '2026-06-19',
            'subtotal' => 5000,
            'vat_amount' => 750,
            'settlement' => SalesReturnService::SETTLEMENT_REDUCE_AR,
        ]);

        $asOf = '2026-06-30';
        $inventory = app(InventoryControlService::class)->build($org->id, $asOf);
        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, $asOf);
        $totalDebit = round($tb->sum('debit'), 4);
        $totalCredit = round($tb->sum('credit'), 4);

        $apAccount = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $cogsAccount = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_COGS);
        $tbBy = $tb->keyBy('account_id');
        $signed = static function ($row, ChartOfAccount $account): float {
            if (! $row) {
                return 0.0;
            }
            $debit = (float) $row['debit'];
            $credit = (float) $row['credit'];

            return $account->isDebitNormal()
                ? round($debit - $credit, 4)
                : round($credit - $debit, 4);
        };
        $apControl = $signed($tbBy->get($apAccount->id), $apAccount);
        $cogs = $signed($tbBy->get($cogsAccount->id), $cogsAccount);
        $supplierLedger = app(SupplierLedgerService::class)->build($supplier, '2026-01-01', $asOf);
        $apSub = ($supplierLedger['closing_nature'] ?? '') === 'Cr'
            ? round((float) $supplierLedger['closing_balance'], 4)
            : round(-1 * (float) ($supplierLedger['closing_balance'] ?? 0), 4);

        $this->assertEqualsWithDelta(0.0, $inventory['difference'], 0.01);
        $this->assertEqualsWithDelta(0.0, $inventory['grni_difference'], 0.01);
        $this->assertEqualsWithDelta(0.0, round($apControl - $apSub, 4), 0.01);
        $this->assertEqualsWithDelta($totalDebit, $totalCredit, 0.01);
        $this->assertGreaterThan(0, abs((float) $inventory['gl_balance']));
        $this->assertGreaterThan(0, $apControl);
        $this->assertGreaterThan(0, $cogs);
    }

    protected function postGrn(int $orgId, int $userId, int $supplierId, int $productId, int $warehouseId, float $qty, float $unitCost, string $suffix)
    {
        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => $suffix.'-'.uniqid(),
            'supplier_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'order_date' => '2026-06-01',
            'status' => 'approved',
            'subtotal' => $qty * $unitCost,
            'vat_amount' => 0,
            'total_amount' => $qty * $unitCost,
            'currency' => 'BDT',
            'created_by' => $userId,
        ]);
        PurchaseOrderLine::query()->create([
            'organization_id' => $orgId,
            'purchase_order_id' => $po->id,
            'product_id' => $productId,
            'description' => 'Line',
            'quantity' => $qty,
            'unit' => 'pcs',
            'unit_price' => $unitCost,
            'line_total' => $qty * $unitCost,
            'warehouse_id' => $warehouseId,
            'line_number' => 1,
        ]);
        $grn = app(GrnService::class)->createFromPo($po, $userId, ['received_date' => '2026-06-10']);

        return app(GrnService::class)->postGrn($grn, $userId)->load('items');
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedProduct(int $orgId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-MIX',
            'name' => 'Mix',
            'is_active' => true,
        ]);
        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-MIX',
            'name' => 'Mix Product',
            'unit' => 'pcs',
            'standard_cost' => 1000,
            'is_active' => true,
        ]);
        $warehouse = Warehouse::query()->create([
            'organization_id' => $orgId,
            'code' => 'WH-MIX',
            'name' => 'Mix WH',
            'type' => 'main',
            'is_active' => true,
        ]);

        return [$product, $warehouse];
    }
}
