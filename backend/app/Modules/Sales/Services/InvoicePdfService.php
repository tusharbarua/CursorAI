<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Models\QuotationTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InvoicePdfService
{
    public function generate(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        $invoice->load([
            'customer', 'template', 'project', 'lines.product',
        ]);

        $template = $invoice->template ?? QuotationTemplate::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('is_default', true)
            ->first();

        $verificationUrl = url("/verify/invoice/{$invoice->verification_code}");
        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($verificationUrl);

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'template' => $template,
            'customer' => $invoice->customer,
            'lines' => $invoice->lines,
            'verificationCode' => $invoice->verification_code,
            'verificationUrl' => $verificationUrl,
            'qrUrl' => $qrUrl,
        ])
            ->setPaper('a4')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true);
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
        $payment->load(['invoice.customer', 'receivedBy']);

        $invoice = $payment->invoice;
        $template = $invoice->template ?? QuotationTemplate::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('is_default', true)
            ->first();

        return Pdf::loadView('pdf.payment-receipt', [
            'payment' => $payment,
            'invoice' => $invoice,
            'customer' => $invoice->customer,
            'template' => $template,
        ])
            ->setPaper('a4')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true);
    }

    public function downloadReceipt(InvoicePayment $payment): Response
    {
        $filename = "{$payment->receipt_number}.pdf";

        return $this->generateReceipt($payment)->download($filename);
    }
}
