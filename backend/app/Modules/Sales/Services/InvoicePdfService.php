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
            'customer', 'template', 'project', 'quotation', 'lines.product', 'creator',
            'payments' => fn ($q) => $q->whereNull('reversed_at'),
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

        $advanceApplied = (float) $invoice->payments
            ->where('allocated_from_advance', true)
            ->sum('amount');
        $directPayments = (float) $invoice->payments
            ->where('allocated_from_advance', false)
            ->where('is_advance', false)
            ->sum('amount');

        return PdfRenderer::configure(Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'template' => $template,
            'customer' => $invoice->customer,
            'lines' => $invoice->lines,
            'verificationCode' => $invoice->verification_code,
            'verificationUrl' => $verificationUrl,
            'qrUrl' => $qrUrl,
            'bankDetails' => $bankDetails,
            'advanceApplied' => $advanceApplied,
            'directPayments' => $directPayments,
            'creditNoteApplied' => 0.0,
            'amountInWords' => \App\Support\AmountInWords::toTaka((float) $invoice->total_amount),
            'generatedAt' => now()->format('d M Y H:i'),
        ]));
    }

    /**
     * Draft invoices always regenerate from the current template.
     * Posted invoices serve the cached PDF when present (document integrity);
     * payment/allocation invalidation rebuilds the cache with the same revision key.
     */
    public function downloadWithPolicy(Invoice $invoice): Response
    {
        $isDraft = $invoice->status === 'draft' || empty($invoice->journal_entry_id);

        if ($isDraft) {
            self::invalidateCache($invoice);

            return $this->download($invoice);
        }

        $cacheKey = self::cacheKey($invoice);
        $cached = Cache::get($cacheKey);
        if ($cached) {
            $binary = base64_decode($cached, true) ?: $cached;
            $filename = "{$invoice->invoice_number}-rev{$invoice->revision_number}.pdf";

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $output = $this->output($invoice);
        Cache::put($cacheKey, base64_encode($output), config('security.pdf_cache_ttl', 3600));

        return $this->download($invoice);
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
