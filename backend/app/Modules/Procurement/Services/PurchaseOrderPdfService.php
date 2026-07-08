<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\DomainUrl;
use App\Support\PdfQrCode;
use App\Support\PdfRenderer;
use App\Support\ProcurementPoTerms;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PurchaseOrderPdfService
{
    public function __construct(
        protected ProcurementSettingsService $procurementSettings
    ) {}

    public function generate(PurchaseOrder $po): \Barryvdh\DomPDF\PDF
    {
        $po->load([
            'supplier',
            'warehouse',
            'project',
            'template',
            'approvals.user',
            'approver',
            'lines.product.category',
        ]);

        $template = $po->template ?? QuotationTemplate::query()
            ->where('organization_id', $po->organization_id)
            ->where('is_default', true)
            ->first();

        $verificationUrl = $po->verification_code
            ? DomainUrl::erpPath("verify/purchase-order/{$po->verification_code}")
            : null;
        $qrUrl = $verificationUrl
            ? PdfQrCode::dataUri($verificationUrl, 120)
            : null;

        $settingsTerms = $this->procurementSettings->getPoGeneralTerms($po->organization_id);
        $generalTerms = ProcurementPoTerms::resolveGeneralTerms($po->terms, $settingsTerms);
        $paymentTerms = ProcurementPoTerms::normalizeForPdf((string) ($po->payment_terms ?? ''));

        return PdfRenderer::configure(Pdf::loadView('pdf.purchase-order', [
            'po' => $po,
            'supplier' => $po->supplier,
            'warehouse' => $po->warehouse,
            'lines' => $po->lines,
            'template' => $template,
            'approvals' => $po->approvals,
            'paymentTerms' => $paymentTerms,
            'generalTerms' => $generalTerms,
            'qrUrl' => $qrUrl,
            'verificationCode' => $po->verification_code,
            'verificationUrl' => $verificationUrl,
        ]));
    }

    public function download(PurchaseOrder $po): Response
    {
        $filename = "{$po->po_number}-rev{$po->revision_number}.pdf";

        return $this->generate($po)->download($filename);
    }

    public function stream(PurchaseOrder $po): Response
    {
        return $this->generate($po)->stream("{$po->po_number}.pdf");
    }

    public function output(PurchaseOrder $po): string
    {
        return $this->generate($po)->output();
    }
}
