<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Quotation;
use Illuminate\Support\Facades\Mail;

class QuotationMailService
{
    public function __construct(
        protected QuotationPdfService $pdfService,
        protected QuotationService $quotationService
    ) {}

    public function send(Quotation $quotation, string $toEmail, ?string $subject = null, ?string $message = null, ?int $userId = null): void
    {
        $quotation = $this->quotationService->loadFull($quotation);
        $pdfContent = $this->pdfService->output($quotation);
        $filename = "{$quotation->quotation_number}-rev{$quotation->revision_number}.pdf";

        $customerName = $this->quotationService->displayCustomerName($quotation);
        $subject = $subject ?? "Solar Energy Proposal — {$quotation->quotation_number} | {$customerName}";

        Mail::send([], [], function ($mail) use ($toEmail, $subject, $message, $customerName, $quotation, $pdfContent, $filename) {
            $body = $message ?? "Dear {$customerName},\n\nPlease find attached our solar EPC quotation {$quotation->quotation_number} for your review.\n\nVerification Code: {$quotation->verification_code}\n\nBest regards,\nAlektra Renewable Team";

            $mail->to($toEmail)
                ->subject($subject)
                ->html(nl2br(e($body)))
                ->attachData($pdfContent, $filename, ['mime' => 'application/pdf']);
        });

        if ($userId) {
            $this->quotationService->markSent($quotation, $userId, 'Sent via email to ' . $toEmail);
        }
    }
}
