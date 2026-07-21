<?php

/**
 * One-off local validation helper — writes Classic Ledger sample PDF under .validation-backups/pdfs.
 * Run: php artisan test --filter=ClassicLedgerSamplePdfExportTest
 */

namespace Tests\Feature;

use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\TestCase;

class ClassicLedgerSamplePdfExportTest extends TestCase
{
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_exports_classic_ledger_sample_pdf_for_review(): void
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

        $response = app(CustomerLedgerService::class)->downloadClassicPdf(
            $customer,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        );

        $binary = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $binary);

        $dir = dirname(base_path()).DIRECTORY_SEPARATOR.'.validation-backups'.DIRECTORY_SEPARATOR.'pdfs';
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $path = $dir.DIRECTORY_SEPARATOR.'classic-ledger-sample-8120-54540-compact-header.pdf';
        file_put_contents($path, $binary);

        $this->assertFileExists($path);
        $this->assertGreaterThan(1000, filesize($path));

        // Sanity: no Closing Balance journal
        $this->assertSame(
            0,
            \App\Modules\Accounting\Models\JournalEntry::query()
                ->where('narration', 'like', '%Closing Balance%')
                ->count()
        );

        fwrite(STDERR, "\nCLASSIC_LEDGER_PDF={$path}\nSIZE=".filesize($path)."\n");
    }
}
