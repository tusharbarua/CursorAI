<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Services\ProjectExpenseTrackingService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingProjectExpenseAndCogsTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_project_expense_verify_posts_one_journal_and_second_verify_does_not_duplicate(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $project = Project::query()->create([
            'organization_id' => $org->id,
            'project_code' => 'PRJ-EXP-'.uniqid(),
            'name' => 'Expense GL Project',
            'customer_id' => $customer->id,
            'project_type' => 'commercial',
            'status' => 'active',
            'current_stage' => 'installation',
            'stage_number' => 1,
            'created_by' => $admin->id,
        ]);

        $entry = ProjectExpenseEntry::query()->create([
            'organization_id' => $org->id,
            'project_id' => $project->id,
            'entry_date' => '2026-06-10',
            'expense_type' => 'material',
            'total_amount' => 4500,
            'status' => 'submitted',
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        $service = app(ProjectExpenseTrackingService::class);
        $verified = $service->verifyExpense($entry, $admin->id);

        $this->assertSame('verified', $verified->status);
        $this->assertNotNull($verified->journal_entry_id);
        $this->assertSame(1, JournalEntry::query()
            ->where('idempotency_key', 'expense:'.$org->id.':'.ProjectExpenseEntry::class.':'.$entry->id)
            ->count());

        $again = $service->verifyExpense($verified, $admin->id);
        $this->assertSame($verified->journal_entry_id, $again->journal_entry_id);
        $this->assertSame(1, JournalEntry::query()
            ->where('source_type', ProjectExpenseEntry::class)
            ->where('source_id', $entry->id)
            ->count());
    }

    public function test_stock_out_for_sale_posts_cogs_once(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);

        $category = ProductCategory::query()->create([
            'organization_id' => $org->id,
            'code' => 'CAT-'.uniqid(),
            'name' => 'Test Category',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'organization_id' => $org->id,
            'category_id' => $category->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'COGS Panel',
            'unit' => 'pcs',
            'selling_price' => 5000,
            'standard_cost' => 2000,
            'vat_rate' => 0,
            'is_active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'organization_id' => $org->id,
            'code' => 'WH-'.uniqid(),
            'name' => 'Main Warehouse',
            'type' => 'main',
            'is_active' => true,
            'is_default' => true,
        ]);

        $stock = app(StockService::class);
        $stock->stockIn($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_cost' => 2000,
            'post_accounting' => false,
        ]);

        $out = $stock->stockOut($org->id, $admin->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'for_sale' => true,
        ]);

        $this->assertNotNull($out->journal_entry_id);
        $key = 'cogs:'.$org->id.':'.StockMovement::class.':'.$out->id;
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', $key)->count());

        $again = app(AccountingPostingService::class)->postCogs(
            $org->id,
            $admin->id,
            StockMovement::class,
            $out->id,
            'COGS-'.$out->id,
            now()->toDateString(),
            (float) $out->total_cost
        );
        $this->assertSame($out->journal_entry_id, $again->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', $key)->count());
    }

    public function test_invoice_posting_does_not_call_post_cogs(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-NO-COGS',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-12',
            'due_date' => '2026-06-30',
            'status' => 'draft',
            'document_status' => 'draft',
            'vat_pricing_mode' => 'zero',
            'vat_rate' => 0,
            'subtotal' => 25000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 25000,
            'paid_amount' => 0,
            'balance_amount' => 25000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        \App\Modules\Sales\Models\InvoiceLine::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $invoice->id,
            'line_number' => 1,
            'sort_order' => 1,
            'description' => 'Service invoice without COGS',
            'quantity' => 1,
            'unit' => 'Job',
            'unit_price' => 25000,
            'discount_amount' => 0,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'line_total' => 25000,
        ]);

        $posted = app(InvoiceService::class)->postInvoice($invoice->fresh(), $admin->id);

        $this->assertNotNull($posted->journal_entry_id);
        $this->assertSame(0, JournalEntry::query()
            ->where('organization_id', $org->id)
            ->where('idempotency_key', 'like', 'cogs:%')
            ->count());
        $this->assertSame(1, JournalEntry::query()
            ->where('idempotency_key', "invoice:{$org->id}:{$invoice->id}:post")
            ->count());
    }
}
