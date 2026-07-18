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
use Illuminate\Support\Facades\DB;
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

    /**
     * Stable content fingerprint for issued-document identity.
     * Must exclude timestamps, tokens, PDF paths, and other volatile metadata.
     */
    public function contentChecksum(Quotation $quotation): string
    {
        $quotation->loadMissing(['lines', 'itemGroups.lines', 'customer']);

        $lines = $quotation->lines
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values()
            ->map(fn ($l) => [
                'id' => (int) $l->id,
                'product_id' => $l->product_id !== null ? (int) $l->product_id : null,
                'description' => (string) ($l->description ?? ''),
                'quantity' => $this->normalizeDecimal($l->quantity),
                'unit_price' => $this->normalizeDecimal($l->unit_price),
                'discount_amount' => $this->normalizeDecimal($l->discount_amount ?? 0),
                'line_total' => $this->normalizeDecimal($l->line_total ?? 0),
                'is_optional' => (bool) ($l->is_optional ?? false),
                'sort_order' => (int) ($l->sort_order ?? 0),
            ])
            ->all();

        $groups = $quotation->itemGroups
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values()
            ->map(fn ($g) => [
                'id' => (int) $g->id,
                'name' => (string) ($g->name ?? ''),
                'sort_order' => (int) ($g->sort_order ?? 0),
                'lines' => $g->lines
                    ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
                    ->values()
                    ->map(fn ($l) => [
                        'id' => (int) $l->id,
                        'description' => (string) ($l->description ?? ''),
                        'quantity' => $this->normalizeDecimal($l->quantity),
                        'unit_price' => $this->normalizeDecimal($l->unit_price),
                        'line_total' => $this->normalizeDecimal($l->line_total ?? 0),
                        'sort_order' => (int) ($l->sort_order ?? 0),
                    ])
                    ->all(),
            ])
            ->all();

        $payload = [
            'id' => (int) $quotation->id,
            'quotation_number' => (string) $quotation->quotation_number,
            'revision' => (int) $quotation->revision_number,
            'title' => (string) ($quotation->title ?? ''),
            'customer_id' => $quotation->customer_id !== null ? (int) $quotation->customer_id : null,
            'guest_name' => (string) ($quotation->guest_name ?? ''),
            'project_location' => (string) ($quotation->project_location ?? ''),
            'contact_person' => (string) ($quotation->contact_person ?? ''),
            'quotation_date' => optional($quotation->quotation_date)?->format('Y-m-d'),
            'valid_until' => optional($quotation->valid_until)?->format('Y-m-d'),
            'validity_days' => $quotation->validity_days !== null ? (int) $quotation->validity_days : null,
            'capacity_kw' => $this->normalizeDecimal($quotation->capacity_kw),
            'subtotal' => $this->normalizeDecimal($quotation->subtotal),
            'discount_amount' => $this->normalizeDecimal($quotation->discount_amount),
            'vat_rate' => $this->normalizeDecimal($quotation->vat_rate),
            'vat_amount' => $this->normalizeDecimal($quotation->vat_amount),
            'vat_type' => (string) ($quotation->vat_type ?? ''),
            'vat_enabled' => (bool) $quotation->vat_enabled,
            'vat_inclusive' => (bool) $quotation->vat_inclusive,
            'total' => $this->normalizeDecimal($quotation->total_amount),
            'currency' => (string) ($quotation->currency ?? 'BDT'),
            'terms_snapshot' => $this->normalizeJson($quotation->terms_snapshot),
            'custom_terms_html' => (string) ($quotation->custom_terms_html ?? ''),
            'terms' => (string) ($quotation->terms ?? ''),
            'customer_notes' => (string) ($quotation->customer_notes ?? ''),
            'solar_summary' => $this->normalizeJson($quotation->solar_summary),
            'lines' => $lines,
            'groups' => $groups,
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function download(Quotation $quotation, bool $forceReissue = false): Response|BinaryFileResponse
    {
        $filename = "{$quotation->quotation_number}-rev{$quotation->revision_number}.pdf";

        if (! $forceReissue) {
            // Always serve the currently issued document when present — never mutate on download.
            $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation);
            if ($integrity['ok'] && $integrity['path'] !== null) {
                return response()->download($integrity['path'], $filename, [
                    'Content-Type' => 'application/pdf',
                ]);
            }
        }

        if ($cached = $this->maybeReuseIssuedPdf($quotation)) {
            return response()->download($cached, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        }

        $binary = $this->issueOrReissue($quotation);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Preview is read-only with respect to issued versions.
     * Serves the issued PDF when one exists; otherwise streams an ephemeral draft
     * render without creating/superseding a version.
     */
    public function stream(Quotation $quotation): Response|BinaryFileResponse
    {
        $filename = "{$quotation->quotation_number}.pdf";

        $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation);
        if ($integrity['ok'] && $integrity['path'] !== null) {
            return response()->file($integrity['path'], [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        if ($cached = $this->maybeReuseIssuedPdf($quotation)) {
            return response()->file($cached, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }

        // Never persist from preview — opening the quotation page must not supersede.
        QuotationVerification::ensureToken($quotation);
        $binary = $this->generate($quotation)->output();

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    public function output(Quotation $quotation, bool $forceReissue = false): string
    {
        if (! $forceReissue) {
            $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation);
            if ($integrity['ok'] && $integrity['path'] !== null) {
                return (string) file_get_contents($integrity['path']);
            }
        }

        if ($cached = $this->maybeReuseIssuedPdf($quotation)) {
            return (string) file_get_contents($cached);
        }

        return $this->issueOrReissue($quotation);
    }

    /**
     * Issue (first time) or reissue (content changed) under a row lock.
     * Idempotent for identical content checksums.
     */
    public function issueOrReissue(Quotation $quotation): string
    {
        return DB::transaction(function () use ($quotation) {
            /** @var Quotation $locked */
            $locked = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            $checksum = $this->contentChecksum($locked);

            if ($path = $this->issuedPathIfChecksumMatches($locked, $checksum)) {
                return (string) file_get_contents($path);
            }

            $previousChecksum = (string) ($locked->content_checksum ?? '');
            $hasIssued = filled($locked->issued_pdf_path)
                && filled($locked->issued_pdf_hash)
                && filled($locked->verification_token);

            // Supersede when content changed, or when checksum was cleared after an edit (dirty).
            $willSupersede = $hasIssued && (
                $previousChecksum === ''
                || ! hash_equals($previousChecksum, $checksum)
            );

            $previousToken = (string) ($locked->verification_token ?? '');

            if ($willSupersede) {
                // In-memory only until store succeeds — QR embeds the new token.
                $locked->verification_token = QuotationVerification::newToken();
            } else {
                QuotationVerification::ensureToken($locked);
                $locked->refresh();
            }

            $binary = $this->generate($locked)->output();

            QuotationVerification::storeIssuedPdf(
                $locked,
                $binary,
                $checksum,
                $willSupersede ? $previousToken : null
            );

            $locked->refresh();

            return $binary;
        });
    }

    protected function maybeReuseIssuedPdf(Quotation $quotation): ?string
    {
        $checksum = $this->contentChecksum($quotation);

        return $this->issuedPathIfChecksumMatches($quotation, $checksum);
    }

    protected function issuedPathIfChecksumMatches(Quotation $quotation, string $checksum): ?string
    {
        if (! filled($quotation->content_checksum)
            || ! hash_equals((string) $quotation->content_checksum, $checksum)) {
            return null;
        }

        $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation);
        if (! $integrity['ok'] || $integrity['path'] === null) {
            return null;
        }

        return $integrity['path'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function saveIssuedFields(Quotation $quotation, array $attributes): void
    {
        $quotation->timestamps = false;
        $quotation->forceFill($attributes)->saveQuietly();
        $quotation->timestamps = true;
    }

    protected function normalizeDecimal(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        return number_format((float) $value, 4, '.', '');
    }

    protected function normalizeJson(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return $this->sortRecursive($value);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    protected function sortRecursive(array $data): array
    {
        foreach ($data as $key => $item) {
            if (is_array($item)) {
                $data[$key] = $this->sortRecursive($item);
            }
        }

        if (array_is_list($data)) {
            return $data;
        }

        ksort($data);

        return $data;
    }
}
