<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillPayment;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Support\RolePermissionMaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class AccountingFoundationAndLedgerTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_taxable_invoice_posts_balanced_ar_revenue_and_vat(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $invoice = Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-TEST-1',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-01',
            'due_date' => '2026-06-30',
            'status' => 'draft',
            'subtotal' => 100000,
            'discount_amount' => 0,
            'vat_rate' => 15,
            'vat_amount' => 15000,
            'total_amount' => 115000,
            'paid_amount' => 0,
            'balance_amount' => 115000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $journal = app(AccountingPostingService::class)->postSalesInvoice(
            $org->id,
            $admin->id,
            $invoice->id,
            $invoice->invoice_number,
            '2026-06-01',
            100000,
            15000,
            'standard',
            $customer->id
        );

        $this->assertSame('posted', $journal->status);
        $this->assertEquals(115000.0, (float) $journal->total_debit);
        $this->assertEquals(115000.0, (float) $journal->total_credit);
        $this->assertCount(3, $journal->lines);

        // Idempotent
        $again = app(AccountingPostingService::class)->postSalesInvoice(
            $org->id,
            $admin->id,
            $invoice->id,
            $invoice->invoice_number,
            '2026-06-01',
            100000,
            15000
        );
        $this->assertSame($journal->id, $again->id);
        $this->assertSame(1, JournalEntry::query()->where('idempotency_key', "invoice:{$org->id}:{$invoice->id}:post")->count());
    }

    public function test_zero_rated_invoice_has_no_vat_line(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);

        $journal = app(AccountingPostingService::class)->postSalesInvoice(
            $org->id,
            $admin->id,
            9991,
            'INV-ZR-1',
            '2026-06-02',
            100000,
            0,
            'zero_rated',
            $customer->id
        );

        $this->assertCount(2, $journal->lines);
        $this->assertEquals(100000.0, (float) $journal->total_debit);
    }

    public function test_classic_ledger_matches_attached_sample_totals(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id, 8120);

        foreach ([55140, 89780, 1500] as $i => $amount) {
            Invoice::query()->create([
                'organization_id' => $org->id,
                'invoice_number' => '157'.($i + 1),
                'invoice_type' => 'standard',
                'customer_id' => $customer->id,
                'invoice_date' => '2026-06-0'.($i + 2),
                'due_date' => '2026-06-30',
                'status' => 'unpaid',
                'document_status' => 'posted',
                'payment_status' => 'unpaid',
                'subtotal' => $amount,
                'discount_amount' => 0,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'total_amount' => $amount,
                'paid_amount' => 0,
                'balance_amount' => $amount,
                'currency' => 'BDT',
                'created_by' => $admin->id,
            ]);
        }

        $invoice = Invoice::query()->where('customer_id', $customer->id)->first();
        InvoicePayment::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => $invoice->id,
            'payment_number' => 'RCP-34',
            'receipt_number' => '34',
            'payment_date' => '2026-06-15',
            'amount' => 100000,
            'payment_method' => 'bank_transfer',
            'received_by' => $admin->id,
        ]);

        $ledger = app(CustomerLedgerService::class)->build($customer, '2026-06-01', '2026-06-22');

        $this->assertEquals(54540.0, $ledger['closing_balance']);
        $this->assertSame('Dr', $ledger['closing_nature']);
        $this->assertEquals(154540.0, $ledger['classic_debit_total']);
        $this->assertEquals(154540.0, $ledger['classic_credit_total']);

        $closingLine = collect($ledger['classic_rows'])->firstWhere('is_closing', true);
        $this->assertNotNull($closingLine);
        $this->assertEquals(54540.0, (float) $closingLine['credit']);
        $this->assertStringContainsString('Closing Balance', $closingLine['particulars']);

        // Presentation-only: no journal for closing balance line.
        $this->assertSame(0, JournalEntry::query()->where('narration', 'like', '%Closing Balance%')->count());
    }

    public function test_classic_ledger_pdf_is_valid(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id, 8120);

        Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-PDF-1',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'document_status' => 'posted',
            'subtotal' => 55140,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 55140,
            'paid_amount' => 0,
            'balance_amount' => 55140,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $response = $this->get('/api/v1/accounting/customers/'.$customer->id.'/ledger/classic-pdf?from=2026-06-01&to=2026-06-22');
        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertGreaterThan(100, strlen($body));

        $dir = storage_path('app/testing');
        File::ensureDirectoryExists($dir);
        $samplePath = $dir.DIRECTORY_SEPARATOR.'classic-ledger-sample.pdf';
        File::put($samplePath, $body);
        $this->assertFileExists($samplePath);
        $this->assertGreaterThan(500, filesize($samplePath));
    }

    public function test_supplier_classic_ledger_matches_sample_totals(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id, 8120);

        $bills = [];
        foreach ([55140, 89780, 1500] as $i => $amount) {
            $bills[] = VendorBill::query()->create([
                'organization_id' => $org->id,
                'bill_number' => 'VB-157'.($i + 1),
                'supplier_id' => $supplier->id,
                'bill_date' => '2026-06-0'.($i + 2),
                'due_date' => '2026-06-30',
                'status' => 'posted',
                'subtotal' => $amount,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'total_amount' => $amount,
                'paid_amount' => 0,
                'balance_amount' => $amount,
                'currency' => 'BDT',
            ]);
        }

        VendorBillPayment::query()->create([
            'organization_id' => $org->id,
            'vendor_bill_id' => $bills[0]->id,
            'supplier_id' => $supplier->id,
            'payment_number' => 'PMT-34',
            'receipt_number' => '34',
            'payment_date' => '2026-06-15',
            'amount' => 100000,
            'payment_method' => 'bank_transfer',
            'paid_by' => $admin->id,
        ]);

        $ledger = app(SupplierLedgerService::class)->build($supplier, '2026-06-01', '2026-06-22');

        $this->assertEquals(54540.0, $ledger['closing_balance']);
        $this->assertSame('Cr', $ledger['closing_nature']);
        $this->assertEquals(154540.0, $ledger['classic_debit_total']);
        $this->assertEquals(154540.0, $ledger['classic_credit_total']);

        $openingLine = collect($ledger['classic_rows'])->firstWhere('is_opening', true);
        $this->assertNotNull($openingLine);
        $this->assertEquals(8120.0, (float) $openingLine['credit']);
        $this->assertStringContainsString('Opening Balance', $openingLine['particulars']);

        $closingLine = collect($ledger['classic_rows'])->firstWhere('is_closing', true);
        $this->assertNotNull($closingLine);
        $this->assertEquals(54540.0, (float) $closingLine['debit']);
        $this->assertStringContainsString('Closing Balance', $closingLine['particulars']);

        $this->assertSame(0, JournalEntry::query()->where('narration', 'like', '%Closing Balance%')->count());
    }

    public function test_supplier_classic_ledger_pdf_is_valid(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id, 8120);

        VendorBill::query()->create([
            'organization_id' => $org->id,
            'bill_number' => 'VB-PDF-1',
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'posted',
            'subtotal' => 55140,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'total_amount' => 55140,
            'paid_amount' => 0,
            'balance_amount' => 55140,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        Sanctum::actingAs($admin);
        app()->instance('current_organization_id', $org->id);

        $response = $this->get('/api/v1/accounting/suppliers/'.$supplier->id.'/ledger/classic-pdf?from=2026-06-01&to=2026-06-22');
        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertGreaterThan(100, strlen($body));
    }

    public function test_super_admin_receives_accounting_permissions_additively(): void
    {
        RolePermissionMaster::ensure();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = \App\Models\Role::findByName('super-admin', 'web');
        $this->assertTrue($role->hasPermissionTo('accounting.customers.view'));
        $this->assertTrue($role->hasPermissionTo('accounting.suppliers.view'));
        $this->assertTrue($role->hasPermissionTo('accounting.dashboard.view'));
        $this->assertTrue($role->hasPermissionTo('accounting.tax-codes.view'));
        $this->assertTrue($role->hasPermissionTo('accounting.account-mappings.view'));
    }

    public function test_audit_command_runs_dry_run(): void
    {
        $this->seedAccountingOrg();
        $this->artisan('accounting:audit-source-postings')->assertSuccessful();
    }
}
