<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Services\VendorBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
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

        $stock = app(StockService::class);
        $stock->stockIn($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_cost' => 1000,
            'post_accounting' => false,
        ]);

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'vat_rate' => 0,
            'vat_inclusive' => false,
            'currency' => 'BDT',
            'lines' => [[
                'product_id' => $product->id,
                'description' => 'Inventory purchase',
                'quantity' => 5,
                'unit' => 'pcs',
                'unit_price' => 1000,
            ]],
        ]);

        app(VendorBillService::class)->postBill($bill, $admin->id);

        $report = app(InventoryControlService::class)->build($org->id, '2026-06-30');

        $this->assertEquals(5000.0, $report['subledger_balance']);
        $this->assertEquals(5000.0, $report['gl_balance']);
        $this->assertEquals(0.0, $report['difference']);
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
            'post_accounting' => false,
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
            'is_default' => true,
        ]);

        return [$product, $warehouse];
    }
}
