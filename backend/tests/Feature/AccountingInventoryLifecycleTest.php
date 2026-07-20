<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\GrniSubledgerService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\PurchaseReturnService;
use App\Modules\Procurement\Services\VendorBillPaymentService;
use App\Modules\Procurement\Services\VendorBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingInventoryLifecycleTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_exact_price_purchase_reconciles_after_grn_and_bill(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 10, 1000);

        $this->assertInventoryReconciled($org->id);
        $this->assertGrniReconciled($org->id, 10000.0);
        $this->assertApBalance($org->id, 0.0);

        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        app(VendorBillService::class)->postBill($bill, $admin->id);

        $this->assertInventoryReconciled($org->id);
        $this->assertGrniReconciled($org->id, 0.0);
        $this->assertApBalance($org->id, 10000.0);
        $this->assertNoDuplicateInventoryOnBill($bill->fresh());
    }

    public function test_higher_supplier_bill_posts_ppv_without_duplicating_inventory(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 10, 1000);

        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        $line = $bill->lines->first();
        $line->update(['unit_price' => 1100, 'line_total' => 11000]);
        $bill->update(['subtotal' => 11000, 'vat_amount' => 0, 'total_amount' => 11000, 'balance_amount' => 11000]);
        app(VendorBillService::class)->postBill($bill->fresh(), $admin->id);

        $ppv = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $entry = JournalEntry::query()->findOrFail($bill->fresh()->journal_entry_id);
        $this->assertEquals(1000.0, (float) $entry->lines->where('account_id', $ppv->id)->sum('debit'));

        $inventory = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_INVENTORY);
        $this->assertEquals(0.0, (float) $entry->lines->where('account_id', $inventory->id)->sum('debit'));
        $this->assertInventoryReconciled($org->id);
        $this->assertGrniReconciled($org->id, 0.0);
        $this->assertApBalance($org->id, 11000.0);
    }

    public function test_lower_supplier_bill_posts_favorable_ppv(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 10, 1000);

        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        $line = $bill->lines->first();
        $line->update(['unit_price' => 900, 'line_total' => 9000]);
        $bill->update(['subtotal' => 9000, 'vat_amount' => 0, 'total_amount' => 9000, 'balance_amount' => 9000]);
        app(VendorBillService::class)->postBill($bill->fresh(), $admin->id);

        $ppv = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $entry = JournalEntry::query()->findOrFail($bill->fresh()->journal_entry_id);
        $this->assertEquals(1000.0, (float) $entry->lines->where('account_id', $ppv->id)->sum('credit'));
        $this->assertInventoryReconciled($org->id);
        $this->assertGrniReconciled($org->id, 0.0);
    }

    public function test_partial_billing_clears_grni_progressively(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 10, 1000);
        $grnItem = $grn->items->first();

        $first = app(VendorBillService::class)->createFromGrn($grn, $admin->id, [
            'lines' => [[
                'grn_item_id' => $grnItem->id,
                'product_id' => $product->id,
                'description' => 'Partial 1',
                'quantity' => 4,
                'unit' => 'pcs',
                'unit_price' => 1000,
                'vat_rate' => 0,
            ]],
        ]);
        app(VendorBillService::class)->postBill($first, $admin->id);

        $this->assertGrniReconciled($org->id, 6000.0);
        $this->assertInventoryReconciled($org->id);

        $second = app(VendorBillService::class)->createFromGrn($grn->fresh(), $admin->id, [
            'lines' => [[
                'grn_item_id' => $grnItem->id,
                'product_id' => $product->id,
                'description' => 'Partial 2',
                'quantity' => 6,
                'unit' => 'pcs',
                'unit_price' => 1000,
                'vat_rate' => 0,
            ]],
        ]);
        app(VendorBillService::class)->postBill($second, $admin->id);

        $this->assertGrniReconciled($org->id, 0.0);
        $this->assertApBalance($org->id, 10000.0);
        $this->assertInventoryReconciled($org->id);
    }

    public function test_multiple_grns_on_one_bill_reconcile(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();

        $grnA = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 5, 1000, 'PO-A');
        $grnB = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 3, 1000, 'PO-B');

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-10',
            'due_date' => '2026-06-30',
            'vat_rate' => 0,
            'lines' => [
                [
                    'grn_item_id' => $grnA->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'GRN A line',
                    'quantity' => 5,
                    'unit_price' => 1000,
                ],
                [
                    'grn_item_id' => $grnB->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'GRN B line',
                    'quantity' => 3,
                    'unit_price' => 1000,
                ],
            ],
        ]);

        app(VendorBillService::class)->postBill($bill, $admin->id);

        $this->assertGrniReconciled($org->id, 0.0);
        $this->assertApBalance($org->id, 8000.0);
        $this->assertInventoryReconciled($org->id);
    }

    public function test_pre_invoice_purchase_return_reverses_grni_and_inventory(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 10, 1000);

        app(PurchaseReturnService::class)->processPreInvoiceReturn($grn, $admin->id, [
            'return_date' => '2026-06-12',
            'lines' => [[
                'grn_item_id' => $grn->items->first()->id,
                'quantity' => 2,
                'warehouse_id' => $warehouse->id,
            ]],
        ]);

        $this->assertGrniReconciled($org->id, 8000.0);
        $this->assertInventoryReconciled($org->id);
        $this->assertEquals(8.0, (float) StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('product_id', $product->id)
            ->value('quantity_on_hand'));
    }

    public function test_post_bill_purchase_return_after_partial_payment(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 10, 1000);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        $bill = app(VendorBillService::class)->postBill($bill, $admin->id);

        $bankCoa = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $bank = \App\Modules\Accounting\Models\BankAccount::query()->create([
            'organization_id' => $org->id,
            'name' => 'Pay Bank',
            'bank_name' => 'Test',
            'account_number' => '001',
            'currency' => 'BDT',
            'chart_of_account_id' => $bankCoa->id,
            'account_id' => $bankCoa->id,
            'is_active' => true,
        ]);

        app(VendorBillPaymentService::class)->recordPayment($bill, $admin->id, [
            'payment_date' => '2026-06-12',
            'amount' => 5000,
            'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id,
        ]);

        app(PurchaseReturnService::class)->processReturn($bill->fresh(), $admin->id, [
            'return_date' => '2026-06-18',
            'lines' => [[
                'vendor_bill_line_id' => $bill->lines->first()->id,
                'quantity' => 2,
                'warehouse_id' => $warehouse->id,
            ]],
        ]);

        $this->assertInventoryReconciled($org->id);
        $this->assertGrniReconciled($org->id, 0.0);
    }

    public function test_posting_blocked_when_grni_mapping_missing(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();

        \App\Modules\Accounting\Models\AccountMapping::query()
            ->where('organization_id', $org->id)
            ->where('mapping_key', AccountMapping::KEY_GOODS_RECEIVED_NOT_INVOICED)
            ->delete();

        \App\Modules\Accounting\Models\ChartOfAccount::query()
            ->where('organization_id', $org->id)
            ->where('code', '2125')
            ->delete();

        $this->expectException(\InvalidArgumentException::class);
        $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 5, 1000);
    }

    protected function assertInventoryReconciled(int $orgId): void
    {
        $report = app(InventoryControlService::class)->build($orgId, '2026-06-30');
        $this->assertEqualsWithDelta(0.0, $report['difference'], 0.01, json_encode($report));
        $this->assertEmpty($report['duplicate_inventory_postings']);
        $this->assertTrue($report['is_reconciled'] || abs($report['difference']) < 0.01);
    }

    protected function assertGrniReconciled(int $orgId, float $expectedSource): void
    {
        $report = app(GrniSubledgerService::class)->build($orgId, '2026-06-30');
        $this->assertEqualsWithDelta($expectedSource, $report['source_balance'], 0.01);
        $this->assertEqualsWithDelta($expectedSource, $report['gl_balance'], 0.01);
        $this->assertEqualsWithDelta(0.0, $report['difference'], 0.01);
    }

    protected function assertApBalance(int $orgId, float $expected): void
    {
        $ap = app(AccountMappingService::class)->require($orgId, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $tb = app(GeneralLedgerService::class)->trialBalance($orgId, '2026-06-30')->keyBy('account_id');
        $row = $tb->get($ap->id);
        $balance = round((float) ($row['credit'] ?? 0) - (float) ($row['debit'] ?? 0), 4);
        $this->assertEqualsWithDelta($expected, $balance, 0.01);

        $supplierTotal = 0.0;
        foreach (\App\Modules\Procurement\Models\Supplier::query()->where('organization_id', $orgId)->get() as $supplier) {
            $ledger = app(SupplierLedgerService::class)->build(
                $supplier,
                '2026-01-01',
                '2026-06-30'
            );
            if ($ledger['closing_nature'] === 'Cr') {
                $supplierTotal = round($supplierTotal + $ledger['closing_balance'], 4);
            }
        }
        $this->assertEqualsWithDelta($expected, $supplierTotal, 0.01);
    }

    protected function assertNoDuplicateInventoryOnBill(VendorBill $bill): void
    {
        $inventory = app(AccountMappingService::class)->require($bill->organization_id, AccountMapping::KEY_INVENTORY);
        $entry = JournalEntry::query()->findOrFail($bill->journal_entry_id);
        $inventoryDebit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $entry->id)
            ->where('account_id', $inventory->id)
            ->sum('debit');
        $this->assertEquals(0.0, $inventoryDebit);
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: \App\Modules\Core\Models\User, 2: \App\Modules\Procurement\Models\Supplier, 3: Product, 4: Warehouse}
     */
    protected function seedContext(): array
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        return [$org, $admin, $supplier, $product, $warehouse];
    }

    protected function postGrn(
        int $orgId,
        int $userId,
        int $supplierId,
        int $productId,
        int $warehouseId,
        float $qty,
        float $unitCost,
        string $poSuffix = '1'
    ): GoodsReceivedNote {
        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => 'PO-'.$poSuffix.'-'.uniqid(),
            'supplier_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'order_date' => '2026-06-01',
            'status' => 'approved',
            'subtotal' => $qty * $unitCost,
            'vat_amount' => 0,
            'vat_rate' => 0,
            'total_amount' => $qty * $unitCost,
            'currency' => 'BDT',
            'created_by' => $userId,
        ]);

        PurchaseOrderLine::query()->create([
            'organization_id' => $orgId,
            'purchase_order_id' => $po->id,
            'product_id' => $productId,
            'description' => 'Item',
            'quantity' => $qty,
            'unit' => 'pcs',
            'unit_price' => $unitCost,
            'line_total' => $qty * $unitCost,
            'warehouse_id' => $warehouseId,
            'line_number' => 1,
        ]);

        $grn = app(GrnService::class)->createFromPo($po, $userId, ['received_date' => '2026-06-10']);

        return app(GrnService::class)->postGrn($grn, $userId);
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedProductAndWarehouse(int $orgId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Inventory Lifecycle',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Lifecycle Item',
            'unit' => 'pcs',
            'standard_cost' => 1000,
            'is_active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'organization_id' => $orgId,
            'code' => 'WH-'.uniqid(),
            'name' => 'Main',
            'type' => 'main',
            'is_active' => true,
        ]);

        return [$product, $warehouse];
    }
}
