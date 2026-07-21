<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\PurchasePriceVarianceService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillLine;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\PurchaseReturnService;
use App\Modules\Procurement\Services\VendorBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingPurchaseReturnTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_partial_purchase_return_reduces_ap_and_inventory_once(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse, $po, $grn, $bill] = $this->seedPostedGrnBill($org->id, $admin->id, $supplier->id, 10, 1000);

        $qtyBefore = (float) StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('product_id', $product->id)
            ->value('quantity_on_hand');

        $billLine = $bill->lines->first();
        $purchaseReturn = app(PurchaseReturnService::class)->processReturn($bill, $admin->id, [
            'lines' => [[
                'vendor_bill_line_id' => $billLine->id,
                'quantity' => 2,
                'warehouse_id' => $warehouse->id,
            ]],
        ]);

        $this->assertNotNull($purchaseReturn->journal_entry_id);
        $this->assertSame(1, JournalEntry::query()
            ->where('idempotency_key', 'purchase_return:'.$org->id.':'.$purchaseReturn->id.':financial')
            ->count());

        $qtyAfter = (float) StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('product_id', $product->id)
            ->value('quantity_on_hand');
        $this->assertEquals($qtyBefore - 2, $qtyAfter);

        $asOf = now()->toDateString();
        $apAccount = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, $asOf)->keyBy('account_id');
        $apRow = $tb->get($apAccount->id);
        $apGl = $apAccount->isDebitNormal()
            ? round((float) ($apRow['debit'] ?? 0) - (float) ($apRow['credit'] ?? 0), 4)
            : round((float) ($apRow['credit'] ?? 0) - (float) ($apRow['debit'] ?? 0), 4);
        $ledger = app(SupplierLedgerService::class)->build($supplier, '2020-01-01', $asOf);
        $apSub = ($ledger['closing_nature'] ?? '') === 'Cr'
            ? round((float) $ledger['closing_balance'], 4)
            : round(-1 * (float) ($ledger['closing_balance'] ?? 0), 4);
        $this->assertEqualsWithDelta($apGl, $apSub, 0.01);
    }

    public function test_cannot_return_more_than_received_quantity(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [, , , , $bill] = $this->seedPostedGrnBill($org->id, $admin->id, $supplier->id, 5, 1000);

        $this->expectException(\InvalidArgumentException::class);
        app(PurchaseReturnService::class)->processReturn($bill, $admin->id, [
            'lines' => [[
                'vendor_bill_line_id' => $bill->lines->first()->id,
                'quantity' => 6,
            ]],
        ]);
    }

    /**
     * @return array{0: Product, 1: Warehouse, 2: PurchaseOrder, 3: mixed, 4: VendorBill}
     */
    protected function seedPostedGrnBill(int $orgId, int $userId, int $supplierId, float $qty, float $unitCost): array
    {
        [$product, $warehouse] = $this->seedProductAndWarehouse($orgId);

        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => 'PO-'.uniqid(),
            'supplier_id' => $supplierId,
            'warehouse_id' => $warehouse->id,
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
            'product_id' => $product->id,
            'description' => 'Item',
            'quantity' => $qty,
            'unit' => 'pcs',
            'unit_price' => $unitCost,
            'line_total' => $qty * $unitCost,
            'warehouse_id' => $warehouse->id,
            'line_number' => 1,
        ]);

        $grn = app(GrnService::class)->createFromPo($po, $userId);
        $grn = app(GrnService::class)->postGrn($grn, $userId);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $userId);
        $bill = app(VendorBillService::class)->postBill($bill, $userId);

        return [$product, $warehouse, $po, $grn, $bill->load('lines.grnItem')];
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedProductAndWarehouse(int $orgId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Purchase Return',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Purchase Item',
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
