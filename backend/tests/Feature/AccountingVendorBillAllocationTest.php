<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\VendorBillService;
use App\Modules\Procurement\Support\VendorBillLineType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingVendorBillAllocationTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_grn_only_bill_clears_grni_without_inventory_debit(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 4, 1000);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        $bill = app(VendorBillService::class)->postBill($bill, $admin->id);

        $this->assertJournalHasNoInventoryDebit($bill->journal_entry_id);
        $this->assertInventoryReconciled($org->id);
        $this->assertGrniZero($org->id);
    }

    public function test_expense_only_bill_debits_operating_expense(): void
    {
        [$org, $admin, $supplier] = array_slice($this->seedContext(), 0, 3);
        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-10',
            'vat_rate' => 0,
            'lines' => [[
                'description' => 'Courier',
                'quantity' => 1,
                'unit_price' => 2500,
                'line_type' => VendorBillLineType::DIRECT_EXPENSE,
            ]],
        ]);
        $bill = app(VendorBillService::class)->postBill($bill, $admin->id);

        $expense = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_OPERATING_EXPENSES);
        $debit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $bill->journal_entry_id)
            ->where('account_id', $expense->id)
            ->sum('debit');
        $this->assertEquals(2500.0, $debit);
    }

    public function test_mixed_grn_and_expense_lines_on_one_bill(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 2, 1000);

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-11',
            'vat_rate' => 0,
            'lines' => [
                [
                    'grn_item_id' => $grn->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'Panels',
                    'quantity' => 2,
                    'unit_price' => 1100,
                ],
                [
                    'description' => 'Freight',
                    'quantity' => 1,
                    'unit_price' => 500,
                    'line_type' => VendorBillLineType::DIRECT_EXPENSE,
                ],
            ],
        ]);
        $bill = app(VendorBillService::class)->postBill($bill, $admin->id);

        $this->assertJournalHasNoInventoryDebit($bill->journal_entry_id);
        $grni = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_GOODS_RECEIVED_NOT_INVOICED);
        $grniDebit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $bill->journal_entry_id)
            ->where('account_id', $grni->id)
            ->sum('debit');
        $this->assertEquals(2000.0, $grniDebit);

        $ppv = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $ppvDebit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $bill->journal_entry_id)
            ->where('account_id', $ppv->id)
            ->sum('debit');
        $this->assertEquals(200.0, $ppvDebit);

        $this->assertInventoryReconciled($org->id);
        $this->assertGrniZero($org->id);
    }

    public function test_multiple_grns_and_partial_billing(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grnA = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 5, 1000, 'PO-A');
        $grnB = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 4, 1000, 'PO-B');

        $partial = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-12',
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
        $this->assertGrniBalance($org->id, 7000.0);

        $multi = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-13',
            'vat_rate' => 0,
            'lines' => [
                [
                    'grn_item_id' => $grnA->fresh()->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'Rest A',
                    'quantity' => 3,
                    'unit_price' => 1000,
                ],
                [
                    'grn_item_id' => $grnB->items->first()->id,
                    'product_id' => $product->id,
                    'description' => 'All B',
                    'quantity' => 4,
                    'unit_price' => 1000,
                ],
            ],
        ]);
        app(VendorBillService::class)->postBill($multi, $admin->id);
        $this->assertGrniZero($org->id);
        $this->assertInventoryReconciled($org->id);
    }

    public function test_overbill_and_wrong_product_are_rejected(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $other = Product::query()->create([
            'organization_id' => $org->id,
            'category_id' => $product->category_id,
            'sku' => 'SKU-OTHER',
            'name' => 'Other',
            'unit' => 'pcs',
            'standard_cost' => 500,
            'is_active' => true,
        ]);
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 2, 1000);

        $this->expectException(InvalidArgumentException::class);
        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-14',
            'vat_rate' => 0,
            'lines' => [[
                'grn_item_id' => $grn->items->first()->id,
                'product_id' => $product->id,
                'description' => 'Overbill',
                'quantity' => 3,
                'unit_price' => 1000,
            ]],
        ]);
        app(VendorBillService::class)->postBill($bill, $admin->id);
    }

    public function test_wrong_product_on_grn_line_rejected_at_post(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $other = Product::query()->create([
            'organization_id' => $org->id,
            'category_id' => $product->category_id,
            'sku' => 'SKU-OTHER2',
            'name' => 'Other2',
            'unit' => 'pcs',
            'standard_cost' => 500,
            'is_active' => true,
        ]);
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 2, 1000);

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-14',
            'vat_rate' => 0,
            'lines' => [[
                'grn_item_id' => $grn->items->first()->id,
                'product_id' => $other->id,
                'description' => 'Wrong product',
                'quantity' => 1,
                'unit_price' => 1000,
            ]],
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(VendorBillService::class)->postBill($bill, $admin->id);
    }

    public function test_inventory_without_grn_rejected(): void
    {
        [$org, $admin, $supplier, $product] = $this->seedContext();

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-15',
            'vat_rate' => 0,
            'lines' => [[
                'product_id' => $product->id,
                'description' => 'No GRN',
                'quantity' => 1,
                'unit_price' => 1000,
            ]],
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(VendorBillService::class)->postBill($bill, $admin->id);
    }

    public function test_header_only_grn_without_item_allocation_rejected(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 2, 1000);

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'goods_received_note_id' => $grn->id,
            'bill_date' => '2026-06-16',
            'vat_rate' => 0,
            'lines' => [[
                'description' => 'Expense with header GRN only',
                'quantity' => 1,
                'unit_price' => 100,
                'line_type' => VendorBillLineType::DIRECT_EXPENSE,
            ]],
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(VendorBillService::class)->postBill($bill, $admin->id);
    }

    public function test_duplicate_bill_post_is_idempotent_at_journal_layer(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 1, 1000);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        app(VendorBillService::class)->postBill($bill, $admin->id);

        $this->expectException(InvalidArgumentException::class);
        app(VendorBillService::class)->postBill($bill->fresh(), $admin->id);
    }

    /**
     * @return array{0: \App\Modules\Core\Models\Organization, 1: mixed, 2: mixed, 3: Product, 4: Warehouse}
     */
    protected function seedContext(): array
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $category = ProductCategory::query()->create([
            'organization_id' => $org->id,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Cat',
            'is_active' => true,
        ]);
        $product = Product::query()->create([
            'organization_id' => $org->id,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Panel',
            'unit' => 'pcs',
            'standard_cost' => 1000,
            'is_active' => true,
        ]);
        $warehouse = Warehouse::query()->create([
            'organization_id' => $org->id,
            'code' => 'WH-'.uniqid(),
            'name' => 'WH',
            'type' => 'main',
            'is_active' => true,
        ]);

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
        string $poSuffix = 'PO'
    ) {
        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => $poSuffix.'-'.uniqid(),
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
        $grn = app(GrnService::class)->createFromPo($po, $userId, ['received_date' => '2026-06-05']);

        return app(GrnService::class)->postGrn($grn, $userId)->load('items');
    }

    protected function assertJournalHasNoInventoryDebit(int $journalId): void
    {
        $inventoryIds = AccountMapping::query()
            ->where('mapping_key', AccountMapping::KEY_INVENTORY)
            ->pluck('chart_of_account_id');
        $debit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $journalId)
            ->whereIn('account_id', $inventoryIds)
            ->sum('debit');
        $this->assertEquals(0.0, $debit);
    }

    protected function assertInventoryReconciled(int $orgId): void
    {
        $report = app(InventoryControlService::class)->build($orgId, '2026-06-30');
        $this->assertEqualsWithDelta(0.0, $report['difference'], 0.01);
        $this->assertEqualsWithDelta(0.0, $report['grni_difference'], 0.01);
    }

    protected function assertGrniZero(int $orgId): void
    {
        $this->assertGrniBalance($orgId, 0.0);
    }

    protected function assertGrniBalance(int $orgId, float $expected): void
    {
        $report = app(InventoryControlService::class)->build($orgId, '2026-06-30');
        $this->assertEqualsWithDelta($expected, (float) $report['grni_gl_balance'], 0.01);
        $this->assertEqualsWithDelta($expected, (float) $report['grni_source_balance'], 0.01);
    }
}
