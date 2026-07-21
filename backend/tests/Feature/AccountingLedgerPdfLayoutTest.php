<?php

namespace Tests\Feature;

use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Core\Models\Organization;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithApi;
use Tests\Concerns\SeedsAccountingOrg;
use Tests\Support\ExtractsPdfText;
use Tests\TestCase;

class AccountingLedgerPdfLayoutTest extends TestCase
{
    use ExtractsPdfText;
    use InteractsWithApi;
    use RefreshDatabase;
    use SeedsAccountingOrg;

    public function test_classic_customer_ledger_pdf_layout_and_totals_unchanged(): void
    {
        [$org, $customer, $admin] = $this->seedSampleLedgerCustomer();

        $ledger = app(CustomerLedgerService::class)->build($customer, '2026-06-01', '2026-06-22');
        $this->assertEquals(54540.0, $ledger['closing_balance']);
        $this->assertEquals(154540.0, $ledger['classic_debit_total']);
        $this->assertEquals(154540.0, $ledger['classic_credit_total']);

        $pdf = app(CustomerLedgerService::class)->downloadClassicPdf(
            $customer,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $this->assertPdfValid($pdf);
        $text = $this->extractPdfText($pdf);

        $this->assertPdfHeaderLayout($pdf, $text, 'CUSTOMER LEDGER', $org->name, $customer->name);
        $this->assertPdfFooterLayout($pdf);
        $this->assertStringContainsString('54,540.00', $text);
    }

    public function test_customer_without_bin_omits_empty_bin_label(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $customer->update([
            'billing_address' => 'Rampura, Dhaka',
            'bin_number' => null,
            'phone' => '01711112222',
        ]);

        Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-LAY-1',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'document_status' => 'posted',
            'subtotal' => 1000,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 1000,
            'paid_amount' => 0,
            'balance_amount' => 1000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $pdf = app(CustomerLedgerService::class)->downloadClassicPdf(
            $customer,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $text = $this->extractPdfText($pdf);
        $this->assertPdfContains($pdf, 'Contact: 01711112222');
        $this->assertStringNotContainsString('BIN:', $text);
    }

    public function test_customer_without_bin_or_contact_omits_both_labels(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id);
        $customer->update([
            'billing_address' => 'Rampura, Dhaka',
            'bin_number' => null,
            'phone' => null,
        ]);

        Invoice::query()->create([
            'organization_id' => $org->id,
            'invoice_number' => 'INV-LAY-2',
            'invoice_type' => 'standard',
            'customer_id' => $customer->id,
            'invoice_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'unpaid',
            'document_status' => 'posted',
            'subtotal' => 500,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'total_amount' => 500,
            'paid_amount' => 0,
            'balance_amount' => 500,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $pdf = app(CustomerLedgerService::class)->downloadClassicPdf(
            $customer,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $text = $this->extractPdfText($pdf);
        $this->assertStringNotContainsString('BIN:', $text);
        $this->assertStringNotContainsString('Contact:', $text);
        $this->assertPdfContains($pdf, 'Rampura, Dhaka');
    }

    public function test_supplier_with_bin_and_contact_renders_conditional_line(): void
    {
        $org = $this->seedAccountingOrg();
        $org->update([
            'address' => 'Ferojshah H/E, Chattogram',
            'bin_number' => '006360884-0505',
            'phone' => '01735954844',
        ]);
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $supplier->update([
            'address' => 'Rampura, Dhaka',
            'bin_number' => '123456789-0001',
            'phone' => '01800001111',
        ]);

        VendorBill::query()->create([
            'organization_id' => $org->id,
            'bill_number' => 'VB-LAY-1',
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'posted',
            'subtotal' => 2000,
            'vat_amount' => 0,
            'total_amount' => 2000,
            'balance_amount' => 2000,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $pdf = app(SupplierLedgerService::class)->downloadClassicPdf(
            $supplier,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $this->assertPdfContains($pdf, 'SUPPLIER LEDGER');
        $this->assertPdfContains($pdf, 'BIN: 006360884-0505, Contact: 01735954844');
        $this->assertPdfContains($pdf, 'BIN: 123456789-0001, Contact: 01800001111');
    }

    public function test_supplier_without_bin_omits_bin_label(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id);
        $supplier->update(['bin_number' => null, 'phone' => '01722223333']);

        VendorBill::query()->create([
            'organization_id' => $org->id,
            'bill_number' => 'VB-LAY-2',
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'posted',
            'subtotal' => 750,
            'vat_amount' => 0,
            'total_amount' => 750,
            'balance_amount' => 750,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $pdf = app(SupplierLedgerService::class)->downloadClassicPdf(
            $supplier,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $text = $this->extractPdfText($pdf);
        $this->assertPdfContains($pdf, 'Contact: 01722223333');
        $this->assertStringNotContainsString('BIN:', $text);
    }

    public function test_modern_customer_statement_pdf_layout(): void
    {
        [$org, $customer, $admin] = $this->seedSampleLedgerCustomer();

        $pdf = app(CustomerLedgerService::class)->downloadModernPdf(
            $customer,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $text = $this->extractPdfText($pdf);
        $this->assertPdfValid($pdf);
        $this->assertPdfHeaderLayout($pdf, $text, 'CUSTOMER STATEMENT', $org->name, $customer->name);
        $this->assertPdfFooterLayout($pdf);
    }

    public function test_modern_supplier_statement_pdf_layout(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $supplier = $this->makeSupplier($org->id, 8120);

        VendorBill::query()->create([
            'organization_id' => $org->id,
            'bill_number' => 'VB-STMT-1',
            'supplier_id' => $supplier->id,
            'bill_date' => '2026-06-05',
            'due_date' => '2026-06-30',
            'status' => 'posted',
            'subtotal' => 55140,
            'vat_amount' => 0,
            'total_amount' => 55140,
            'balance_amount' => 55140,
            'currency' => 'BDT',
            'created_by' => $admin->id,
        ]);

        $pdf = app(SupplierLedgerService::class)->downloadModernPdf(
            $supplier,
            '2026-06-01',
            '2026-06-22',
            $admin->id
        )->getContent();

        $text = $this->extractPdfText($pdf);
        $this->assertPdfValid($pdf);
        $this->assertPdfHeaderLayout($pdf, $text, 'SUPPLIER STATEMENT', $org->name, $supplier->name);
        $this->assertPdfFooterLayout($pdf);
    }

    public function test_multi_page_classic_ledger_pdf_generates_successfully(): void
    {
        $org = $this->seedAccountingOrg();
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id, 8120);

        for ($i = 1; $i <= 100; $i++) {
            Invoice::query()->create([
                'organization_id' => $org->id,
                'invoice_number' => 'INV-MP-LAY-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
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
                'paid_amount' => 0,
                'balance_amount' => 1000 + $i,
                'currency' => 'BDT',
                'created_by' => $admin->id,
            ]);
        }

        $pdf = app(CustomerLedgerService::class)->downloadClassicPdf(
            $customer,
            '2026-01-01',
            '2026-06-30',
            $admin->id
        )->getContent();

        $this->assertPdfValid($pdf, 50000);
        $this->assertPdfFooterLayout($pdf);
        $this->assertGreaterThan(1, substr_count($pdf, '/Type /Page'));
    }

    /**
     * @return array{0: Organization, 1: \App\Modules\Sales\Models\Customer, 2: \App\Modules\Core\Models\User}
     */
    private function seedSampleLedgerCustomer(): array
    {
        $org = $this->seedAccountingOrg();
        $org->update([
            'address' => 'Ferojshah H/E, Chattogram',
            'bin_number' => '006360884-0505',
            'phone' => '01735954844',
        ]);
        $admin = $this->actingAsRole('accounts', $org, true);
        $customer = $this->makeCustomer($org->id, 8120);
        $customer->update([
            'billing_address' => 'Rampura, Dhaka',
            'bin_number' => '999888777-0001',
            'phone' => '01735954844',
        ]);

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

        return [$org, $customer, $admin];
    }

    private function assertPdfHeaderLayout(
        string $pdf,
        string $text,
        string $documentTitle,
        string $companyName,
        string $partyName
    ): void {
        $this->assertPdfContains($pdf, $documentTitle);
        $this->assertPdfContains($pdf, $companyName);
        $this->assertPdfContains($pdf, $partyName);

        $titlePos = strpos($text, $documentTitle);
        $companyPos = strpos($text, $companyName);
        $partyPos = strpos($text, $partyName);

        if ($titlePos !== false && $companyPos !== false && $partyPos !== false) {
            $this->assertLessThan($companyPos, $titlePos, 'Document title should precede company name in PDF text order.');
            $this->assertLessThan($partyPos, $companyPos, 'Company name should precede party name in PDF text order.');
        }
    }

    private function assertPdfFooterLayout(string $pdf): void
    {
        $this->assertPdfContains($pdf, 'Generated:');
        $this->assertPdfContains($pdf, 'Page');
        $this->assertPdfContains($pdf, 'of');
    }
}
