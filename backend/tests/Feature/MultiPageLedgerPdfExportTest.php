<?php

/**
 * Multi-page ledger PDF validation artifacts for visual review.
 * Run: php artisan test --filter=MultiPageLedgerPdfExportTest
 */

namespace Tests\Feature;

use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Procurement\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class MultiPageLedgerPdfExportTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_exports_multi_page_customer_and_supplier_ledgers(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id, 8120);
        $supplier = $this->makeSupplier($org->id);

        for ($i = 1; $i <= 100; $i++) {
            Invoice::query()->create([
                'organization_id' => $org->id,
                'invoice_number' => 'INV-MP-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'invoice_type' => 'standard',
                'customer_id' => $customer->id,
                'invoice_date' => '2026-06-01',
                'due_date' => '2026-06-30',
                'status' => 'unpaid',
                'document_status' => 'posted',
                'subtotal' => 1000 + $i,
                'discount_amount' => 0,
                'vat_amount' => 0,
                'total_amount' => 1000 + $i,
                'currency' => 'BDT',
                'created_by' => $admin->id,
            ]);
        }

        InvoicePayment::query()->create([
            'organization_id' => $org->id,
            'invoice_id' => Invoice::query()->where('customer_id', $customer->id)->value('id'),
            'payment_number' => 'RCP-MP-1',
            'payment_date' => '2026-06-20',
            'amount' => 25000,
            'payment_method' => 'bank_transfer',
            'received_by' => $admin->id,
        ]);

        for ($i = 1; $i <= 100; $i++) {
            VendorBill::query()->create([
                'organization_id' => $org->id,
                'bill_number' => 'BILL-MP-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'supplier_id' => $supplier->id,
                'bill_date' => '2026-06-01',
                'due_date' => '2026-06-30',
                'status' => 'posted',
                'subtotal' => 800 + $i,
                'vat_amount' => 0,
                'total_amount' => 800 + $i,
                'balance_amount' => 800 + $i,
                'currency' => 'BDT',
                'created_by' => $admin->id,
            ]);
        }

        $dir = dirname(base_path()).DIRECTORY_SEPARATOR.'.validation-backups'.DIRECTORY_SEPARATOR.'pdfs';
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $customerPdf = app(CustomerLedgerService::class)->downloadClassicPdf(
            $customer,
            '2026-01-01',
            '2026-06-30',
            $admin->id
        )->getContent();

        $supplierPdf = app(SupplierLedgerService::class)->downloadClassicPdf(
            $supplier,
            '2026-01-01',
            '2026-06-30',
            $admin->id
        )->getContent();

        $customerPath = $dir.DIRECTORY_SEPARATOR.'classic-ledger-customer-100-rows-compact-header.pdf';
        $supplierPath = $dir.DIRECTORY_SEPARATOR.'classic-ledger-supplier-100-rows-compact-header.pdf';

        file_put_contents($customerPath, $customerPdf);
        file_put_contents($supplierPath, $supplierPdf);

        $this->assertFileExists($customerPath);
        $this->assertFileExists($supplierPath);
        $this->assertStringStartsWith('%PDF-', $customerPdf);
        $this->assertStringStartsWith('%PDF-', $supplierPdf);
        $this->assertGreaterThan(50000, filesize($customerPath));
        $this->assertGreaterThan(50000, filesize($supplierPath));

        fwrite(STDERR, "\nCUSTOMER_LEDGER_PDF={$customerPath}\nSUPPLIER_LEDGER_PDF={$supplierPath}\n");

        $customerStmt = app(CustomerLedgerService::class)->downloadModernPdf(
            $customer,
            '2026-01-01',
            '2026-06-30',
            $admin->id
        )->getContent();

        $supplierStmt = app(SupplierLedgerService::class)->downloadModernPdf(
            $supplier,
            '2026-01-01',
            '2026-06-30',
            $admin->id
        )->getContent();

        $customerStmtPath = $dir.DIRECTORY_SEPARATOR.'modern-customer-statement-compact-header.pdf';
        $supplierStmtPath = $dir.DIRECTORY_SEPARATOR.'modern-supplier-statement-compact-header.pdf';

        file_put_contents($customerStmtPath, $customerStmt);
        file_put_contents($supplierStmtPath, $supplierStmt);

        $this->assertFileExists($customerStmtPath);
        $this->assertFileExists($supplierStmtPath);
        $this->assertStringStartsWith('%PDF-', $customerStmt);
        $this->assertStringStartsWith('%PDF-', $supplierStmt);

        fwrite(STDERR, "CUSTOMER_STATEMENT_PDF={$customerStmtPath}\nSUPPLIER_STATEMENT_PDF={$supplierStmtPath}\n");
    }
}
