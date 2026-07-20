<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\VendorBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingInventoryControlTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_inventory_control_report_zero_difference_when_gl_matches_subledger(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 5, 1000);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        app(VendorBillService::class)->postBill($bill, $admin->id);

        $report = app(InventoryControlService::class)->build($org->id, '2026-06-30');

        $this->assertEquals(5000.0, $report['subledger_balance']);
        $this->assertEquals(5000.0, $report['gl_balance']);
        $this->assertEquals(0.0, $report['difference']);
        $this->assertEquals(0.0, $report['grni_difference']);
        $this->assertTrue($report['is_reconciled']);
    }

    public function test_inventory_control_report_surfaces_mismatch_diagnostics(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        app(StockService::class)->stockIn($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_cost' => 2000,
        ]);

        StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->update(['quantity_on_hand' => -1]);

        $report = app(InventoryControlService::class)->build($org->id, '2026-06-30');

        $this->assertGreaterThan(0, abs($report['difference']));
        $this->assertFalse($report['is_reconciled']);
        $this->assertNotEmpty($report['negative_inventory']);
    }

    protected function postGrn(
        int $orgId,
        int $userId,
        int $supplierId,
        int $productId,
        int $warehouseId,
        float $qty,
        float $unitCost
    ) {
        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => 'PO-'.uniqid(),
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
            'name' => 'Inventory Test',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Stock Item',
            'unit' => 'pcs',
            'selling_price' => 2500,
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
