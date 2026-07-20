<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\PurchasePriceVarianceService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\VendorBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingPurchasePriceVarianceTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_equal_grn_and_bill_values_post_without_ppv_line(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $bill = $this->postGrnBill($org->id, $admin->id, $supplier->id, 10, 1000, 1000);

        $ppv = app(AccountMappingService::class)->find($org->id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $entry = JournalEntry::query()->findOrFail($bill->journal_entry_id);
        $ppvLines = $entry->lines->where('account_id', $ppv?->id);
        $this->assertCount(0, $ppvLines);
    }

    public function test_higher_bill_posts_unfavorable_ppv(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $bill = $this->postGrnBill($org->id, $admin->id, $supplier->id, 10, 1000, 1100);

        $ppv = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $entry = JournalEntry::query()->findOrFail($bill->journal_entry_id);
        $ppvDebit = (float) $entry->lines->where('account_id', $ppv->id)->sum('debit');
        $this->assertEquals(1000.0, $ppvDebit);
    }

    public function test_lower_bill_posts_favorable_ppv(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $bill = $this->postGrnBill($org->id, $admin->id, $supplier->id, 10, 1000, 900);

        $ppv = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $entry = JournalEntry::query()->findOrFail($bill->journal_entry_id);
        $ppvCredit = (float) $entry->lines->where('account_id', $ppv->id)->sum('credit');
        $this->assertEquals(1000.0, $ppvCredit);
    }

    public function test_posting_fails_when_ppv_mapping_required_but_missing(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $bill = $this->buildGrnBill($org->id, $admin->id, $supplier->id, 10, 1000, 1100);

        \App\Modules\Accounting\Models\AccountMapping::query()
            ->where('organization_id', $org->id)
            ->where('mapping_key', AccountMapping::KEY_PURCHASE_PRICE_VARIANCE)
            ->delete();

        \App\Modules\Accounting\Models\ChartOfAccount::query()
            ->where('organization_id', $org->id)
            ->where('code', '5195')
            ->delete();

        $this->expectException(\InvalidArgumentException::class);
        app(VendorBillService::class)->postBill($bill, $admin->id);
    }

    protected function postGrnBill(int $orgId, int $userId, int $supplierId, float $qty, float $grnCost, float $billUnitPrice): VendorBill
    {
        $bill = $this->buildGrnBill($orgId, $userId, $supplierId, $qty, $grnCost, $billUnitPrice);

        return app(VendorBillService::class)->postBill($bill, $userId);
    }

    protected function buildGrnBill(int $orgId, int $userId, int $supplierId, float $qty, float $grnCost, float $billUnitPrice): VendorBill
    {
        [$product, $warehouse] = $this->seedProductAndWarehouse($orgId);

        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => 'PO-'.uniqid(),
            'supplier_id' => $supplierId,
            'warehouse_id' => $warehouse->id,
            'order_date' => '2026-06-01',
            'status' => 'approved',
            'subtotal' => $qty * $grnCost,
            'vat_amount' => 0,
            'vat_rate' => 0,
            'total_amount' => $qty * $grnCost,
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
            'unit_price' => $grnCost,
            'line_total' => $qty * $grnCost,
            'warehouse_id' => $warehouse->id,
            'line_number' => 1,
        ]);

        $grn = app(GrnService::class)->createFromPo($po, $userId, ['received_date' => '2026-06-10']);
        $grn = app(GrnService::class)->postGrn($grn, $userId);

        $bill = app(VendorBillService::class)->createFromGrn($grn, $userId);
        $line = $bill->lines->first();
        $line->update([
            'unit_price' => $billUnitPrice,
            'line_total' => $qty * $billUnitPrice,
        ]);
        $bill->update([
            'subtotal' => $qty * $billUnitPrice,
            'vat_amount' => 0,
            'total_amount' => $qty * $billUnitPrice,
            'balance_amount' => $qty * $billUnitPrice,
        ]);

        return $bill->fresh()->load('lines.grnItem', 'goodsReceivedNote');
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedProductAndWarehouse(int $orgId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-'.uniqid(),
            'name' => 'PPV Test',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'PPV Item',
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
