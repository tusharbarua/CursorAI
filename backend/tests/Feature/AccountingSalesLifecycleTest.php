<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingSalesLifecycleTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_sales_invoice_posts_revenue_vat_and_ar_without_cogs(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 100000, 15000);
        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $this->assertNotNull($posted->journal_entry_id);
        $this->assertSame(0, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('idempotency_key', 'like', 'cogs:%')
            ->count());
    }

    public function test_stock_out_posts_inventory_and_cogs_once(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        [$product, $warehouse] = $this->seedStockedProduct($org->id, $admin->id);

        $out = app(StockService::class)->stockOut($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'for_sale' => true,
        ]);

        $this->assertNotNull($out->journal_entry_id);
        $key = 'cogs:'.$org->id.':'.StockMovement::class.':'.$out->id;
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', $key)->count());
    }

    public function test_service_invoice_does_not_post_inventory_or_cogs(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-SVC-'.uniqid(),
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-12',
            'due_date' => '2026-06-30',
            'status' => 'draft',
            'subtotal' => 5000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 5000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Installation service',
            'quantity' => 1,
            'unit' => 'job',
            'unit_price' => 5000,
            'line_total' => 5000,
        ]);

        $posted = app(InvoiceService::class)->postInvoice($invoice, $admin->id);
        $this->assertNotNull($posted->journal_entry_id);
        $this->assertSame(0, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('idempotency_key', 'like', 'cogs:%')
            ->count());
    }

    public function test_invoice_retry_does_not_duplicate_posting(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $invoice = $this->makeDraftInvoice($org->id, $admin->id, $customer->id, 20000, 0);
        $first = app(InvoiceService::class)->postInvoice($invoice, $admin->id);

        $this->expectException(\InvalidArgumentException::class);
        app(InvoiceService::class)->postInvoice($first, $admin->id);
    }

    protected function makeDraftInvoice(int $orgId, int $userId, int $customerId, float $subtotal, float $vat): Invoice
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
            'currency' => 'BDT',
            'tax_treatment' => $vat > 0 ? 'standard' : 'zero_rated',
            'created_by' => $userId,
        ]);

        InvoiceLine::query()->create([
            'organization_id' => $orgId,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'description' => 'Solar panel supply',
            'quantity' => 1,
            'unit' => 'lot',
            'unit_price' => $subtotal,
            'line_total' => $subtotal,
        ]);

        return $invoice;
    }

    /**
     * @return array{0: Product, 1: Warehouse}
     */
    protected function seedStockedProduct(int $orgId, int $userId): array
    {
        $category = ProductCategory::query()->create([
            'organization_id' => $orgId,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Sales Test',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $orgId,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Sellable Item',
            'unit' => 'pcs',
            'standard_cost' => 3000,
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
            'quantity' => 5,
            'unit_cost' => 3000,
            'post_accounting' => false,
        ]);

        return [$product, $warehouse];
    }
}
