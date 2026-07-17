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
use App\Support\QuotationTermsSnapshot;
use App\Support\QuotationVerification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QuotationPdfService
{
    public function __construct(
        protected EnvironmentalImpactCalculator $environmentalImpact,
        protected QuotationTermsRenderer $termsRenderer
    ) {}

    public function generate(Quotation $quotation, bool $force = false): \Barryvdh\DomPDF\PDF
    {
        $timings = [];
        $t0 = microtime(true);

        $quotation->load([
            'customer', 'template', 'termsSet.clauses',
            'lines.product.category',
            'lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order'),
            'itemGroups.lines.product.category',
            'itemGroups.lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order'),
        ]);
        $timings['eager_load_ms'] = (int) ((microtime(true) - $t0) * 1000);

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

        $tEnv = microtime(true);
        $environmentalImpact = $this->environmentalImpact->forQuotation($quotation);
        $timings['env_impact_ms'] = (int) ((microtime(true) - $tEnv) * 1000);

        $termsIntro = null;
        $termsClauses = [];
        $customTermsHtml = null;
        $plainTerms = null;
        $includeTermsInPdf = true;

        $tTerms = microtime(true);
        $snapshot = is_array($quotation->terms_snapshot) ? $quotation->terms_snapshot : null;
        if ($snapshot) {
            $rendered = QuotationTermsSnapshot::forPdf($snapshot, $quotation, $this->termsRenderer);
            $includeTermsInPdf = $rendered['include_in_pdf'];
            $termsIntro = $rendered['intro'];
            $termsClauses = $rendered['clauses'];
        } elseif ($quotation->termsSet) {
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
        $timings['terms_ms'] = (int) ((microtime(true) - $tTerms) * 1000);

        $warrantyNotes = $this->termsRenderer->render($template?->warranty_notes, $quotation);
        $termsDisclaimer = $this->termsRenderer->render($template?->disclaimer, $quotation);

        $tCover = microtime(true);
        $cover = QuotationCoverPage::resolve($quotation, $template);
        $timings['cover_qr_ms'] = (int) ((microtime(true) - $tCover) * 1000);

        $qrUrl = $cover['qrUrl'];
        $verificationUrl = $cover['verificationUrl'];
        $proposalSignature = QuotationProposalSignature::resolve($template);

        $tRender = microtime(true);
        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.quotation', [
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
            'verificationUrl' => $verificationUrl,
            'environmentalImpact' => $environmentalImpact,
            'termsIntro' => $termsIntro,
            'termsClauses' => $termsClauses,
            'customTermsHtml' => $customTermsHtml,
            'plainTerms' => $plainTerms,
            'warrantyNotes' => $warrantyNotes,
            'termsDisclaimer' => $termsDisclaimer,
            'includeTermsInPdf' => $includeTermsInPdf,
        ]));
        $timings['dompdf_ms'] = (int) ((microtime(true) - $tRender) * 1000);
        $timings['total_ms'] = (int) ((microtime(true) - $t0) * 1000);

        if (config('app.debug') || config('quotation_verification.log_pdf_timings', false)) {
            Log::info('quotation.pdf.timings', array_merge([
                'quotation' => $quotation->quotation_number,
            ], $timings));
        }

        return $pdf;
    }

    public function contentChecksum(Quotation $quotation): string
    {
        $quotation->loadMissing(['lines', 'itemGroups.lines', 'termsSet.clauses']);

        $payload = [
            'id' => $quotation->id,
            'revision' => $quotation->revision_number,
            'updated_at' => optional($quotation->updated_at)?->timestamp,
            'total' => (string) $quotation->total_amount,
            'subtotal' => (string) $quotation->subtotal,
            'vat' => (string) $quotation->vat_amount,
            'terms_snapshot' => $quotation->terms_snapshot,
            'lines' => $quotation->lines->map(fn ($l) => [
                $l->id, $l->quantity, $l->unit_price, $l->description, $l->updated_at?->timestamp,
            ])->all(),
            'groups' => $quotation->itemGroups->map(fn ($g) => [
                $g->id,
                $g->lines->map(fn ($l) => [$l->id, $l->quantity, $l->unit_price])->all(),
            ])->all(),
        ];

        return hash('sha256', json_encode($payload));
    }

    public function download(Quotation $quotation): Response|BinaryFileResponse
    {
        $filename = "{$quotation->quotation_number}-rev{$quotation->revision_number}.pdf";

        if ($cached = $this->maybeReuseIssuedPdf($quotation)) {
            return response()->download($cached, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        }

        $pdf = $this->generate($quotation);
        $binary = $pdf->output();
        $this->persistIssuedPdf($quotation, $binary);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function stream(Quotation $quotation): Response|BinaryFileResponse
    {
        $filename = "{$quotation->quotation_number}.pdf";

        if ($cached = $this->maybeReuseIssuedPdf($quotation)) {
            return response()->file($cached, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        $pdf = $this->generate($quotation);
        $binary = $pdf->output();
        $this->persistIssuedPdf($quotation, $binary);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    public function output(Quotation $quotation): string
    {
        if ($cached = $this->maybeReuseIssuedPdf($quotation)) {
            return (string) file_get_contents($cached);
        }

        $binary = $this->generate($quotation)->output();
        $this->persistIssuedPdf($quotation, $binary);

        return $binary;
    }

    protected function maybeReuseIssuedPdf(Quotation $quotation): ?string
    {
        $checksum = $this->contentChecksum($quotation);
        if (! $quotation->content_checksum || ! hash_equals((string) $quotation->content_checksum, $checksum)) {
            return null;
        }

        $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation);
        if (! $integrity['ok'] || $integrity['path'] === null) {
            return null;
        }

        return $integrity['path'];
    }

    protected function persistIssuedPdf(Quotation $quotation, string $binary): void
    {
        QuotationVerification::ensureToken($quotation);
        QuotationVerification::storeIssuedPdf($quotation, $binary);
        $quotation->forceFill([
            'content_checksum' => $this->contentChecksum($quotation->fresh()),
        ])->saveQuietly();
    }
}
