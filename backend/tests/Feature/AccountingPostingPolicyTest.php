<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Support\JournalSourceType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Services\GrnService;
use App\Modules\Procurement\Services\VendorBillService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingPostingPolicyTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_grn_linked_bill_does_not_debit_inventory(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 2, 1000);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        $bill = app(VendorBillService::class)->postBill($bill, $admin->id);

        $inventory = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_INVENTORY);
        $debit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $bill->journal_entry_id)
            ->where('account_id', $inventory->id)
            ->sum('debit');
        $this->assertEquals(0.0, $debit);
        $this->assertSame(JournalSourceType::VENDOR_BILL, JournalEntry::query()->find($bill->journal_entry_id)?->source_type);
    }

    public function test_goods_receipt_does_not_credit_accounts_payable(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 2, 1000);

        $ap = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $credit = (float) JournalEntryLine::query()
            ->where('journal_entry_id', $grn->journal_entry_id)
            ->where('account_id', $ap->id)
            ->sum('credit');
        $this->assertEquals(0.0, $credit);
    }

    public function test_stock_in_post_accounting_is_rejected(): void
    {
        [$org, $admin, , $product, $warehouse] = $this->seedContext();

        $this->expectException(InvalidArgumentException::class);
        app(StockService::class)->stockIn($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_cost' => 100,
            'post_accounting' => true,
        ]);
    }

    public function test_direct_inventory_vendor_bill_posting_helper_is_rejected(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);

        $this->expectException(InvalidArgumentException::class);
        app(AccountingPostingService::class)->postVendorBill(
            $org->id,
            $admin->id,
            999001,
            'VB-LEGACY',
            '2026-06-01',
            1000,
            0,
            true,
            $supplier->id
        );
    }

    public function test_invoice_post_does_not_create_cogs_journal(): void
    {
        [$org, $admin, , $product] = $this->seedContext();
        $customer = $this->makeCustomer($org->id);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-POL-1',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-10',
            'due_date' => '2026-06-30',
            'status' => 'draft',
            'subtotal' => 5000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 5000,
            'balance_amount' => 5000,
            'currency' => 'BDT',
            'tax_treatment' => 'zero_rated',
            'created_by' => $admin->id,
        ]);
        InvoiceLine::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'product_id' => $product->id,
            'description' => 'Sale',
            'quantity' => 1,
            'unit' => 'pcs',
            'unit_price' => 5000,
            'line_total' => 5000,
            'vat_amount' => 0,
        ]);

        app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $this->assertSame(0, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('source_type', JournalSourceType::COGS)
            ->count());
    }

    public function test_source_transaction_has_single_active_posting_journal(): void
    {
        [$org, $admin, $supplier, $product, $warehouse] = $this->seedContext();
        $grn = $this->postGrn($org->id, $admin->id, $supplier->id, $product->id, $warehouse->id, 1, 1000);
        $bill = app(VendorBillService::class)->createFromGrn($grn, $admin->id);
        app(VendorBillService::class)->postBill($bill, $admin->id);

        $this->assertSame(1, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('source_type', JournalSourceType::VENDOR_BILL)
            ->where('source_id', $bill->id)
            ->count());
        $this->assertSame(1, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('idempotency_key', "grn:{$org->id}:{$grn->id}:post")
            ->count());
    }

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
            'name' => 'Product',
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

    protected function postGrn(int $orgId, int $userId, int $supplierId, int $productId, int $warehouseId, float $qty, float $unitCost)
    {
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
}
