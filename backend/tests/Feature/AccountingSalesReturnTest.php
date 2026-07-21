<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\SalesReturnService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingSalesReturnTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_partial_sales_return_posts_financial_and_cogs_reversal_at_historical_cost(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        [$product, $warehouse] = $this->seedStockedProduct($org->id, $admin->id, 5000);

        $invoice = $this->makeProductInvoice($org->id, $admin->id, $customer->id, $product->id, 2, 10000, 1500);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        app(StockService::class)->stockOut($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'for_sale' => true,
            'reference_type' => Invoice::class,
            'reference_id' => $posted->id,
        ]);

        $creditNote = app(SalesReturnService::class)->processReturn($posted, $admin->id, [
            'lines' => [['invoice_line_id' => $posted->lines->first()->id, 'quantity' => 1, 'warehouse_id' => $warehouse->id]],
            'settlement' => SalesReturnService::SETTLEMENT_REDUCE_AR,
        ]);

        $this->assertNotNull($creditNote->journal_entry_id);
        $this->assertNotNull($creditNote->inventory_journal_entry_id);
        $this->assertSame(1, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('idempotency_key', 'sales_return:'.$org->id.':'.$creditNote->id.':financial')
            ->count());
        $this->assertSame(1, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('idempotency_key', 'sales_return:'.$org->id.':'.$creditNote->id.':cogs')
            ->count());

        $level = StockLevel::query()
            ->where('organization_id', $org->id)
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->first();
        $this->assertEquals(9.0, (float) $level->quantity_on_hand);

        $returnMovement = StockMovement::query()
            ->where('reference_type', CreditNote::class)
            ->where('reference_id', $creditNote->id)
            ->first();
        $this->assertEquals(5000.0, (float) $returnMovement->unit_cost);
    }

    public function test_sales_return_idempotency_key_prevents_duplicate_journal(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $invoice = $this->makeServiceInvoice($org->id, $admin->id, $customer->id, 5000, 0);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $first = app(SalesReturnService::class)->processReturnIdempotent($posted, $admin->id, [
            'subtotal' => 2000,
            'vat_amount' => 0,
        ], 'retry-key-1');

        $second = app(SalesReturnService::class)->processReturnIdempotent($posted, $admin->id, [
            'subtotal' => 2000,
            'vat_amount' => 0,
        ], 'retry-key-1');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('reference_type', CreditNote::class)
            ->count());
    }

    public function test_service_return_does_not_create_inventory_or_cogs_entries(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $invoice = $this->makeServiceInvoice($org->id, $admin->id, $customer->id, 8000, 0);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $creditNote = app(SalesReturnService::class)->processReturn($posted, $admin->id, [
            'subtotal' => 8000,
            'vat_amount' => 0,
        ]);

        $this->assertNull($creditNote->inventory_journal_entry_id);
        $this->assertSame(0, StockMovement::query()
            ->where('reference_type', CreditNote::class)
            ->count());
    }

    public function test_cannot_return_more_than_delivered_quantity(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        [$product, $warehouse] = $this->seedStockedProduct($org->id, $admin->id, 3000);
        $invoice = $this->makeProductInvoice($org->id, $admin->id, $customer->id, $product->id, 5, 50000, 0);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        app(StockService::class)->stockOut($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'for_sale' => true,
            'reference_type' => Invoice::class,
            'reference_id' => $posted->id,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(SalesReturnService::class)->processReturn($posted, $admin->id, [
            'lines' => [['invoice_line_id' => $posted->lines->first()->id, 'quantity' => 3, 'warehouse_id' => $warehouse->id]],
        ]);
    }

    public function test_fully_paid_invoice_return_uses_customer_credit_settlement(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $invoice = $this->makeServiceInvoice($org->id, $admin->id, $customer->id, 10000, 1500);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);
        $posted->update(['paid_amount' => 11500, 'balance_amount' => 0, 'status' => 'paid']);

        $creditNote = app(SalesReturnService::class)->processReturn($posted, $admin->id, [
            'subtotal' => 10000,
            'vat_amount' => 1500,
            'settlement' => SalesReturnService::SETTLEMENT_CUSTOMER_CREDIT,
        ]);

        $advances = app(AccountMappingService::class)->require($org->id, AccountMapping::KEY_CUSTOMER_ADVANCES);
        $entry = JournalEntry::query()->findOrFail($creditNote->journal_entry_id);
        $creditLine = $entry->lines->firstWhere('account_id', $advances->id);
        $this->assertNotNull($creditLine);
        $this->assertEquals(11500.0, (float) $creditLine->credit);
    }

    protected function makeProductInvoice(int $orgId, int $userId, int $customerId, int $productId, float $qty, float $subtotal, float $vat): Invoice
    {
        $invoice = Invoice::query()->create([
            'organization_id' => $orgId,
            'invoice_number' => 'INV-'.uniqid(),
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
            'tax_treatment' => $vat > 0 ? 'standard' : 'zero_rated',
            'created_by' => $userId,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $orgId,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'product_id' => $productId,
            'description' => 'Product line',
            'quantity' => $qty,
            'unit' => 'pcs',
            'unit_price' => $subtotal / max($qty, 1),
            'line_total' => $subtotal,
            'vat_amount' => $vat,
        ]);

        return $invoice->load('lines');
    }

    protected function makeServiceInvoice(int $orgId, int $userId, int $customerId, float $subtotal, float $vat): Invoice
    {
        $invoice = Invoice::query()->create([
            'organization_id' => $orgId,
            'invoice_number' => 'INV-SVC-'.uniqid(),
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
            'created_by' => $userId,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $orgId,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Service',
            'quantity' => 1,
            'unit' => 'job',
            'unit_price' => $subtotal,
            'line_total' => $subtotal,
            'vat_amount' => $vat,
        ]);

        return $invoice->load('lines');
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedStockedProduct(int $orgId, int $userId, float $unitCost): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Return Test',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Return Item',
            'unit' => 'pcs',
            'standard_cost' => $unitCost,
            'is_active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'organization_id' => $orgId,
            'code' => 'WH-'.uniqid(),
            'name' => 'Store',
            'type' => 'main',
            'is_active' => true,
        ]);

        app(StockService::class)->stockIn($orgId, $userId, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_cost' => $unitCost,
            'post_accounting' => false,
        ]);

        return [$product, $warehouse];
    }
}
