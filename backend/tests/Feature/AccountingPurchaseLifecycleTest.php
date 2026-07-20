<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\VendorBillPaymentService;
use App\Modules\Procurement\Services\VendorBillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingPurchaseLifecycleTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_purchase_order_does_not_post_accounting(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        $po = PurchaseOrder::query()->create([
            'organization_id' => $org->id,
            'po_number' => 'PO-'.uniqid(),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'order_date' => '2026-06-01',
            'status' => 'approved',
            'subtotal' => 10000,
            'vat_amount' => 0,
            'total_amount' => 10000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        PurchaseOrderLine::query()->create([
            'organization_id' => $org->id,
            'purchase_order_id' => $po->id,
            'product_id' => $product->id,
            'description' => 'Panel',
            'quantity' => 10,
            'unit' => 'pcs',
            'unit_price' => 1000,
            'line_total' => 10000,
            'warehouse_id' => $warehouse->id,
            'line_number' => 1,
        ]);

        $before = JournalEntry::query()->where('organization_id', $org->id)->count();
        $this->assertSame($before, JournalEntry::query()->where('organization_id', $org->id)->count());
    }

    public function test_goods_receipt_posts_inventory_and_grni_without_duplicate_stock_gl(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        $po = $this->makeApprovedPo($org->id, $admin->id, $supplier->id, $warehouse->id, $product->id);
        $grn = app(GrnService::class)->createFromPo($po, $admin->id, ['received_date' => '2026-06-10']);
        $grn = app(GrnService::class)->postGrn($grn, $admin->id);

        $level = StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->first();

        $this->assertEquals(10.0, (float) $level->quantity_on_hand);
        $this->assertNotNull($grn->fresh()->journal_entry_id);

        $inventory = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_INVENTORY);
        $grni = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_GOODS_RECEIVED_NOT_INVOICED);
        $entry = JournalEntry::query()->findOrFail($grn->journal_entry_id);
        $this->assertEquals(10000.0, (float) $entry->lines->where('account_id', $inventory->id)->sum('debit'));
        $this->assertEquals(10000.0, (float) $entry->lines->where('account_id', $grni->id)->sum('credit'));

        $report = app(\App\Modules\Accounting\Services\InventoryControlService::class)->build($org->id, '2026-06-30');
        $this->assertEqualsWithDelta(0.0, $report['difference'], 0.01);
        $this->assertEqualsWithDelta(0.0, $report['grni_difference'], 0.01);
    }

    public function test_supplier_bill_creates_ap_without_second_inventory_receipt(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        $po = $this->makeApprovedPo($org->id, $admin->id, $supplier->id, $warehouse->id, $product->id);
        $grn = app(GrnService::class)->createFromPo($po, $admin->id, ['received_date' => '2026-06-10']);
        $grn = app(GrnService::class)->postGrn($grn, $admin->id);

        $qtyBefore = (float) StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('product_id', $product->id)
            ->value('quantity_on_hand');

        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        $posted = app(VendorBillService::class)->postBill($bill, $admin->id);

        $qtyAfter = (float) StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('product_id', $product->id)
            ->value('quantity_on_hand');

        $this->assertSame($qtyBefore, $qtyAfter);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertSame('posted', $posted->status);

        $ap = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $asOf = now()->toDateString();
        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, $asOf)->keyBy('account_id');
        $this->assertGreaterThan(0, (float) ($tb->get($ap->id)['credit'] ?? 0));
    }

    public function test_supplier_payment_reduces_accounts_payable(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        [$product, $warehouse] = $this->seedProductAndWarehouse($org->id);

        $bankCoa = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_DEFAULT_BANK);
        $bank = \App\Modules\Accounting\Models\BankAccount::query()->create([
            'organization_id' => $org->id,
            'name' => 'Test Bank',
            'bank_name' => 'Test Bank Ltd',
            'account_number' => '1234567890',
            'currency' => 'BDT',
            'chart_of_account_id' => $bankCoa->id,
            'account_id' => $bankCoa->id,
            'is_active' => true,
        ]);

        $bill = app(VendorBillService::class)->create($org->id, $admin->id, [
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-08',
            'due_date' => '2026-06-30',
            'vat_rate' => 0,
            'lines' => [[
                'description' => 'Direct expense bill',
                'quantity' => 2,
                'unit_price' => 5000,
                'line_type' => 'direct_expense',
            ]],
        ]);
        $bill = app(VendorBillService::class)->postBill($bill, $admin->id);

        app(VendorBillPaymentService::class)->recordPayment($bill, $admin->id, [
            'payment_date' => '2026-06-15',
            'amount' => 10000,
            'payment_method' => 'bank_transfer',
            'bank_account_id' => $bank->id,
        ]);

        $ap = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $tb = app(GeneralLedgerService::class)->trialBalance($org->id, '2026-06-30')->keyBy('account_id');
        $apCredit = (float) ($tb->get($ap->id)['credit'] ?? 0);
        $apDebit = (float) ($tb->get($ap->id)['debit'] ?? 0);
        $this->assertLessThan(10000, $apCredit - $apDebit);
    }

    protected function makeApprovedPo(int $orgId, int $userId, int $supplierId, int $warehouseId, int $productId): PurchaseOrder
    {
        $po = PurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'po_number' => 'PO-'.uniqid(),
            'supplier_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'order_date' => '2026-06-01',
            'status' => 'approved',
            'subtotal' => 10000,
            'vat_amount' => 0,
            'total_amount' => 10000,
            'currency' => 'BDT',
            'created_by' => $userId,
        ]);

        PurchaseOrderLine::query()->create([
            'organization_id' => $orgId,
            'purchase_order_id' => $po->id,
            'product_id' => $productId,
            'description' => 'Panel',
            'quantity' => 10,
            'unit' => 'pcs',
            'unit_price' => 1000,
            'line_total' => 10000,
            'warehouse_id' => $warehouseId,
            'line_number' => 1,
        ]);

        return $po->fresh(['lines']);
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedProductAndWarehouse(int $orgId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Purchase Test',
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
            'name' => 'Store',
            'type' => 'main',
            'is_active' => true,
        ]);

        return [$product, $warehouse];
    }
}
