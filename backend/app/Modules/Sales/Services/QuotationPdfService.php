<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class QuotationPdfService
{
    public function generate(Quotation $quotation): \Barryvdh\DomPDF\PDF
    {
        $quotation->load([
            'customer', 'template', 'termsSet.clauses',
            'lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order'),
            'itemGroups.lines',
        ]);

        $template = $quotation->template ?? QuotationTemplate::query()
            ->where('organization_id', $quotation->organization_id)
            ->where('is_default', true)
            ->first();

        $verificationUrl = url("/verify/quotation/{$quotation->verification_code}");
        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($verificationUrl);

        return Pdf::loadView('pdf.quotation', [
            'quotation' => $quotation,
            'template' => $template,
            'customer' => $quotation->customer,
            'lines' => $quotation->lines,
            'groups' => $quotation->itemGroups,
            'terms' => $quotation->termsSet,
            'solarSummary' => $quotation->solar_summary ?? [],
            'verificationCode' => $quotation->verification_code,
            'verificationUrl' => $verificationUrl,
            'qrUrl' => $qrUrl,
        ])
            ->setPaper('a4')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true);
    }

    public function download(Quotation $quotation): Response
    {
        $filename = "{$quotation->quotation_number}-rev{$quotation->revision_number}.pdf";

        return $this->generate($quotation)->download($filename);
    }

    public function stream(Quotation $quotation): Response
    {
        return $this->generate($quotation)->stream("{$quotation->quotation_number}.pdf");
    }

    public function output(Quotation $quotation): string
    {
        return $this->generate($quotation)->output();
    }
}
