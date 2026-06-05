<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\CompanyBankDetails;
use App\Support\EnvironmentalImpactCalculator;
use App\Support\PdfRenderer;
use App\Support\QuotationCoverPage;
use App\Support\QuotationProposalSignature;
use App\Support\QuotationTermsRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class QuotationPdfService
{
    public function __construct(
        protected EnvironmentalImpactCalculator $environmentalImpact,
        protected QuotationTermsRenderer $termsRenderer
    ) {}

    public function generate(Quotation $quotation): \Barryvdh\DomPDF\PDF
    {
        $quotation->load([
            'customer', 'template', 'termsSet.clauses',
            'lines.product.category',
            'lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order'),
            'itemGroups.lines.product.category',
            'itemGroups.lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order'),
        ]);

        $template = $quotation->template ?? QuotationTemplate::query()
            ->where('organization_id', $quotation->organization_id)
            ->where('is_default', true)
            ->first();

        $customer = $quotation->customer;
        $styling = $template?->styling ?? [];
        $primaryColor = $styling['primary_color'] ?? '#059669';
        $bankDetails = CompanyBankDetails::resolveForPdf(
            $quotation->organization_id,
            $template?->bank_details
        );

        $environmentalImpact = $this->environmentalImpact->forQuotation($quotation);

        $termsIntro = null;
        $termsClauses = [];
        $customTermsHtml = null;
        $plainTerms = null;
        $includeTermsInPdf = true;

        if ($quotation->termsSet) {
            $includeTermsInPdf = (bool) ($quotation->termsSet->include_in_pdf ?? true);

            if ($includeTermsInPdf) {
                $termsIntro = $this->termsRenderer->render($quotation->termsSet->intro, $quotation);
                $termsClauses = $quotation->termsSet->clauses
                    ->where('is_enabled', true)
                    ->sortBy('sort_order')
                    ->map(fn ($clause) => [
                        'title' => $clause->title,
                        'content' => $this->termsRenderer->render($clause->content, $quotation),
                    ])
                    ->values()
                    ->all();
            }
        } elseif ($quotation->custom_terms_html) {
            $customTermsHtml = $this->termsRenderer->renderHtml($quotation->custom_terms_html, $quotation);
        } elseif ($quotation->terms) {
            $plainTerms = $this->termsRenderer->render($quotation->terms, $quotation);
        }

        $warrantyNotes = $this->termsRenderer->render($template?->warranty_notes, $quotation);
        $termsDisclaimer = $this->termsRenderer->render($template?->disclaimer, $quotation);
        $cover = QuotationCoverPage::resolve($quotation, $template);
        $qrUrl = $cover['qrUrl'];
        $proposalSignature = QuotationProposalSignature::resolve($template);

        return PdfRenderer::configure(Pdf::loadView('pdf.quotation', [
            'quotation' => $quotation,
            'template' => $template,
            'cover' => $cover,
            'proposalSignature' => $proposalSignature,
            'customerName' => $customer?->name ?? $quotation->guest_name ?? 'Valued Customer',
            'contactPerson' => $quotation->contact_person ?? $customer?->contact_person,
            'phone' => $customer?->phone ?? $quotation->guest_phone,
            'email' => $customer?->email ?? $quotation->guest_email,
            'address' => $quotation->guest_address ?? $customer?->billing_address ?? $customer?->site_address,
            'lines' => $quotation->lines,
            'groups' => $quotation->itemGroups,
            'vatEnabled' => (bool) $quotation->vat_enabled,
            'bankDetails' => $bankDetails,
            'primaryColor' => $primaryColor,
            'qrUrl' => $qrUrl,
            'environmentalImpact' => $environmentalImpact,
            'termsIntro' => $termsIntro,
            'termsClauses' => $termsClauses,
            'customTermsHtml' => $customTermsHtml,
            'plainTerms' => $plainTerms,
            'warrantyNotes' => $warrantyNotes,
            'termsDisclaimer' => $termsDisclaimer,
            'includeTermsInPdf' => $includeTermsInPdf,
        ]));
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
