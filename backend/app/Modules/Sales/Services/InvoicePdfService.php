<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\CompanyBankDetails;
use App\Support\DomainUrl;
use App\Support\PdfQrCode;
use App\Support\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class InvoicePdfService
{
    public static function cacheKey(Invoice $invoice): string
    {
        return "invoice_pdf:{$invoice->organization_id}:{$invoice->id}";
    }

    public static function invalidateCache(Invoice $invoice): void
    {
        Cache::forget(self::cacheKey($invoice));
    }

    public function generate(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        $invoice->load([
            'customer', 'template', 'project', 'lines.product',
        ]);

        $template = $invoice->template ?? QuotationTemplate::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('is_default', true)
            ->first();

        $verificationUrl = DomainUrl::erpPath("verify/invoice/{$invoice->verification_code}");
        $qrUrl = PdfQrCode::dataUri($verificationUrl, 120);

        $bankDetails = CompanyBankDetails::resolveForPdf(
            $invoice->organization_id,
            $template?->bank_details
        );

        return PdfRenderer::configure(Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'template' => $template,
            'customer' => $invoice->customer,
            'lines' => $invoice->lines,
            'verificationCode' => $invoice->verification_code,
            'verificationUrl' => $verificationUrl,
            'qrUrl' => $qrUrl,
            'bankDetails' => $bankDetails,
        ]));
    }

    public function download(Invoice $invoice): Response
    {
        $filename = "{$invoice->invoice_number}-rev{$invoice->revision_number}.pdf";

        return $this->generate($invoice)->download($filename);
    }

    public function stream(Invoice $invoice): Response
    {
        return $this->generate($invoice)->stream("{$invoice->invoice_number}.pdf");
    }

    public function output(Invoice $invoice): string
    {
        return $this->generate($invoice)->output();
    }

    public function generateReceipt(InvoicePayment $payment): \Barryvdh\DomPDF\PDF
    {
        $payment->load(['invoice.customer', 'invoice.template', 'customer', 'project', 'receivedBy']);

        $invoice = $payment->invoice;
        $customer = $payment->customer ?? $invoice?->customer;
        $organizationId = (int) ($payment->organization_id
            ?? $invoice?->organization_id
            ?? $customer?->organization_id);

        $template = $invoice?->template;
        if (! $template && $organizationId) {
            $template = QuotationTemplate::query()
                ->where('organization_id', $organizationId)
                ->where('is_default', true)
                ->first();
        }

        $isUnappliedAdvance = (bool) $payment->is_advance && ! $payment->invoice_id;
        $isAllocation = (bool) $payment->allocated_from_advance;
        $receiptTitle = match (true) {
            $isUnappliedAdvance => 'Customer Advance / Unapplied Receipt',
            $isAllocation => 'Advance Applied Against Invoice',
            default => 'Payment Against Invoice',
        };

        return PdfRenderer::configure(Pdf::loadView('pdf.payment-receipt', [
            'payment' => $payment,
            'invoice' => $invoice,
            'customer' => $customer,
            'template' => $template,
            'receiptTitle' => $receiptTitle,
            'isUnappliedAdvance' => $isUnappliedAdvance,
            'isAllocation' => $isAllocation,
        ]));
    }

    public function downloadReceipt(InvoicePayment $payment): Response
    {
        $filename = ($payment->receipt_number ?: $payment->payment_number ?: 'receipt').'.pdf';

        return $this->generateReceipt($payment)->download($filename);
    }
}
