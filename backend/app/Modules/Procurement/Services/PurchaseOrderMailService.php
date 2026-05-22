<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Models\PurchaseOrder;
use Illuminate\Support\Facades\Mail;

class PurchaseOrderMailService
{
    public function __construct(
        protected PurchaseOrderPdfService $pdfService,
        protected PurchaseOrderService $purchaseOrders
    ) {}

    public function send(PurchaseOrder $po, string $toEmail, ?string $subject = null, ?string $message = null, ?int $userId = null): void
    {
        $po = $this->purchaseOrders->loadFull($po);
        $pdfContent = $this->pdfService->output($po);
        $filename = "{$po->po_number}-rev{$po->revision_number}.pdf";

        $subject = $subject ?? "Purchase Order {$po->po_number} from Alektra Renewable";
        $supplierName = $po->supplier?->name ?? 'Supplier';

        Mail::send([], [], function ($mail) use ($toEmail, $subject, $message, $supplierName, $po, $pdfContent, $filename) {
            $body = $message ?? "Dear {$supplierName},\n\nPlease find attached Purchase Order {$po->po_number} for your processing.\n\nBest regards,\nAlektra Renewable Procurement Team";

            $mail->to($toEmail)
                ->subject($subject)
                ->html(nl2br(e($body)))
                ->attachData($pdfContent, $filename, ['mime' => 'application/pdf']);
        });

        if ($userId) {
            $this->purchaseOrders->markSent($po, $userId, 'Sent via email to ' . $toEmail);
        }
    }
}
