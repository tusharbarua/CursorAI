<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\QuotationVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class PublicQuotationVerifyController extends ApiController
{
    public function show(Request $request, string $token): JsonResponse
    {
        if ($this->tooManyAttempts($request)) {
            return $this->error('Too many verification attempts. Please try again later.', 429);
        }

        $resolved = QuotationVerification::resolveByToken($token);
        if (! $resolved) {
            Log::info('quotation.verify.not_found', ['token_prefix' => substr($token, 0, 8)]);

            return $this->success([
                'status' => 'not_found',
                'title' => 'Invalid Verification Link',
                'message' => 'This verification link is invalid or the quotation could not be found.',
            ]);
        }

        $quotation = $resolved['quotation'];
        $archive = $resolved['archive'];
        $status = QuotationVerification::resolveStatus($quotation, $archive);

        $integrity = null;
        $pdfAvailable = false;

        if (in_array($status, ['valid', 'expired', 'superseded'], true)
            && filled($archive?->issued_pdf_path ?? $quotation->issued_pdf_path)) {
            $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation, $archive);
            if (! $integrity['ok']) {
                Log::warning('quotation.verify.integrity_failed', [
                    'quotation' => $quotation->quotation_number,
                    'revision' => $archive?->revision_number ?? $quotation->revision_number,
                    'reason' => $integrity['reason'],
                ]);

                if ($status === 'valid') {
                    $status = 'integrity_failed';
                }
            } elseif ($status === 'superseded') {
                $pdfAvailable = (bool) config('quotation_verification.allow_superseded_pdf_download', true);
            } else {
                $pdfAvailable = true;
            }
        }

        $title = match ($status) {
            'valid' => 'Verified and Valid',
            'expired' => 'Expired',
            'superseded' => 'Superseded',
            'revoked' => 'Revoked',
            'not_issued' => 'Not Issued',
            'integrity_failed' => $integrity['title'] ?? 'Document integrity check failed',
            default => 'Invalid Verification Link',
        };

        $customerName = QuotationVerification::maskCustomerName(
            $quotation->customer?->name ?? $quotation->guest_name
        );

        $latestToken = $archive?->superseded_by_token
            ?? ($status === 'superseded' ? $quotation->verification_token : null);

        return $this->success([
            'status' => $status,
            'title' => $title,
            'verified' => $status === 'valid',
            'quotation_number' => $quotation->quotation_number,
            'revision_number' => $archive?->revision_number ?? $quotation->revision_number,
            'customer_name' => $customerName,
            'project_title' => $quotation->title,
            'project_location' => $quotation->project_location,
            'quotation_date' => $quotation->quotation_date?->format('d M Y'),
            'valid_until' => $quotation->valid_until?->format('d M Y'),
            'quotation_status' => $quotation->status,
            'total_amount' => $status === 'valid' ? (float) $quotation->total_amount : null,
            'currency' => $quotation->currency ?? 'BDT',
            'company_name' => QuotationVerification::companyName($quotation),
            'issued_by' => 'Alektra Renewable',
            'document_hash' => $archive?->issued_pdf_hash ?? $quotation->issued_pdf_hash,
            'issued_at' => ($archive?->issued_pdf_at ?? $quotation->issued_pdf_at)?->toIso8601String(),
            'revoked_at' => $quotation->verification_revoked_at?->toIso8601String(),
            'revoke_reason' => $status === 'revoked' ? $quotation->verification_revoke_reason : null,
            'has_issued_pdf' => filled($archive?->issued_pdf_path ?? $quotation->issued_pdf_path),
            'pdf_available' => $pdfAvailable && $status !== 'revoked' && $status !== 'integrity_failed',
            'integrity_ok' => $integrity['ok'] ?? null,
            'latest_verification_token' => $latestToken,
            'message' => match ($status) {
                'integrity_failed' => 'The stored document could not be verified. Please contact Alektra Renewable.',
                'revoked' => $quotation->verification_revoke_reason ?: 'This quotation verification has been revoked.',
                'superseded' => 'This quotation version has been superseded by a newer issued document.',
                default => null,
            },
        ]);
    }

    public function pdf(Request $request, string $token): Response|JsonResponse|BinaryFileResponse
    {
        if ($this->tooManyAttempts($request, 'pdf')) {
            return $this->error('Too many verification attempts. Please try again later.', 429);
        }

        $resolved = QuotationVerification::resolveByToken($token);
        if (! $resolved) {
            return $this->error('Invalid verification link.', 404);
        }

        $quotation = $resolved['quotation'];
        $archive = $resolved['archive'];
        $status = QuotationVerification::resolveStatus($quotation, $archive);

        if (in_array($status, ['revoked', 'not_found', 'not_issued'], true)) {
            return $this->error('This quotation document is not available for download.', 403);
        }

        if ($status === 'superseded'
            && ! (bool) config('quotation_verification.allow_superseded_pdf_download', true)) {
            return $this->error('This superseded quotation document is not available for download.', 403);
        }

        $integrity = QuotationVerification::verifyIssuedPdfIntegrity($quotation, $archive);
        if (! $integrity['ok'] || $integrity['path'] === null) {
            Log::warning('quotation.verify.pdf_integrity_failed', [
                'quotation' => $quotation->quotation_number,
                'revision' => $archive?->revision_number ?? $quotation->revision_number,
                'reason' => $integrity['reason'],
            ]);

            return $this->error($integrity['title'] ?? 'Document integrity check failed', 409);
        }

        $filename = "{$quotation->quotation_number}-issued.pdf";

        return response()->file($integrity['path'], [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function tooManyAttempts(Request $request, string $suffix = 'show'): bool
    {
        $limit = (int) config('quotation_verification.rate_limit_per_minute', 30);
        $key = 'quotation-verify:'.$suffix.':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return true;
        }

        RateLimiter::hit($key, 60);

        return false;
    }
}
