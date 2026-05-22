<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Invoice;
use Illuminate\Support\Facades\Mail;

class InvoiceMailService
{
    public function __construct(
        protected InvoicePdfService $pdfService,
        protected InvoiceService $invoiceService
    ) {}

    public function send(Invoice $invoice, string $toEmail, ?string $subject = null, ?string $message = null, ?int $userId = null): void
    {
        $invoice = $this->invoiceService->loadFull($invoice);
        $pdfContent = $this->pdfService->output($invoice);
        $filename = "{$invoice->invoice_number}-rev{$invoice->revision_number}.pdf";

        $subject = $subject ?? "Tax Invoice {$invoice->invoice_number} from Alektra Renewable";
        $customerName = $invoice->customer?->name ?? 'Valued Customer';

        Mail::send([], [], function ($mail) use ($toEmail, $subject, $message, $customerName, $invoice, $pdfContent, $filename) {
            $body = $message ?? "Dear {$customerName},\n\nPlease find attached tax invoice {$invoice->invoice_number} (Mushak Challan: {$invoice->mushak_challan_no}).\n\nVerification Code: {$invoice->verification_code}\n\nBest regards,\nAlektra Renewable Team";

            $mail->to($toEmail)
                ->subject($subject)
                ->html(nl2br(e($body)))
                ->attachData($pdfContent, $filename, ['mime' => 'application/pdf']);
        });

        if ($userId) {
            $invoice->update(['sent_at' => now()]);
        }
    }
}
