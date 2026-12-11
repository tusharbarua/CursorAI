<?php

namespace App\Support;

use App\Modules\Core\Models\Organization;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationIssuedArchive;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class QuotationVerification
{
    public static function ensureToken(Quotation $quotation): string
    {
        if (filled($quotation->verification_token)) {
            return (string) $quotation->verification_token;
        }

        $token = self::newToken();
        $quotation->timestamps = false;
        $quotation->forceFill(['verification_token' => $token])->saveQuietly();
        $quotation->timestamps = true;

        return $token;
    }

    public static function newToken(): string
    {
        $bytes = max(16, min(32, (int) config('quotation_verification.token_bytes', 32)));

        return Str::lower(bin2hex(random_bytes($bytes)));
    }

    public static function publicUrl(Quotation $quotation, ?string $base = null): string
    {
        $token = self::ensureToken($quotation);
        $verificationBase = rtrim(
            (string) ($base ?: config('quotation_verification.url_base', DomainUrl::erpPath('verify/quotation'))),
            '/'
        );

        return "{$verificationBase}/{$token}";
    }

    /**
     * @return array{quotation: Quotation, archive: ?QuotationIssuedArchive}|null
     */
    public static function resolveByToken(string $token): ?array
    {
        $token = trim($token);
        if ($token === '' || strlen($token) < 32) {
            return null;
        }

        $quotation = Quotation::withoutGlobalScope('organization')
            ->withTrashed()
            ->where('verification_token', $token)
            ->first();

        if ($quotation) {
            return ['quotation' => $quotation, 'archive' => null];
        }

        $archive = QuotationIssuedArchive::withoutGlobalScope('organization')
            ->where('verification_token', $token)
            ->first();

        if (! $archive) {
            return null;
        }

        $quotation = Quotation::withoutGlobalScope('organization')
            ->withTrashed()
            ->find($archive->quotation_id);
        if (! $quotation) {
            return null;
        }

        return ['quotation' => $quotation, 'archive' => $archive];
    }

    public static function findByToken(string $token): ?Quotation
    {
        return self::resolveByToken($token)['quotation'] ?? null;
    }

    public static function resolveStatus(Quotation $quotation, ?QuotationIssuedArchive $archive = null): string
    {
        if ($archive) {
            return 'superseded';
        }

        if ($quotation->trashed() || in_array($quotation->status, ['cancelled', 'rejected'], true)) {
            return 'revoked';
        }

        if ($quotation->verification_revoked_at) {
            return 'revoked';
        }

        if ($quotation->superseded_at) {
            return 'superseded';
        }

        if ($quotation->valid_until && $quotation->valid_until->endOfDay()->isPast()) {
            return 'expired';
        }

        if (in_array($quotation->status, ['draft'], true) && ! $quotation->issued_pdf_path) {
            return 'not_issued';
        }

        return 'valid';
    }

    public static function issuedPdfDisk(): string
    {
        return (string) config('quotation_verification.pdf_disk', 'local');
    }

    public static function issuedPdfDirectory(): string
    {
        return trim((string) config('quotation_verification.pdf_directory', 'quotations'), '/');
    }

    /**
     * Store a newly issued PDF.
     *
     * Supersede only when content actually changed (caller passes $previousTokenToArchive).
     * Identical content checksums must never rotate tokens or create archives.
     *
     * @param  string|null  $previousTokenToArchive  Old token to archive when reissuing; null = first issue or same-content rewrite.
     * @return array{reused: bool, superseded: bool, path: string, hash: string}
     */
    public static function storeIssuedPdf(
        Quotation $quotation,
        string $binary,
        string $contentChecksum,
        ?string $previousTokenToArchive = null
    ): array {
        $hash = hash('sha256', $binary);
        $diskName = self::issuedPdfDisk();
        $disk = Storage::disk($diskName);
        $dir = self::issuedPdfDirectory();

        $path = sprintf(
            '%s/%d/issued/%s-rev%d.pdf',
            $dir,
            $quotation->organization_id,
            $quotation->quotation_number,
            $quotation->revision_number
        );

        // Idempotent reuse: same content + same bytes + file present → no mutation.
        if (filled($quotation->content_checksum)
            && hash_equals((string) $quotation->content_checksum, $contentChecksum)
            && filled($quotation->issued_pdf_hash)
            && hash_equals((string) $quotation->issued_pdf_hash, $hash)
            && filled($quotation->issued_pdf_path)
            && $disk->exists((string) $quotation->issued_pdf_path)
        ) {
            return [
                'reused' => true,
                'superseded' => false,
                'path' => (string) $quotation->issued_pdf_path,
                'hash' => (string) $quotation->issued_pdf_hash,
            ];
        }

        // Same content checksum but missing/corrupt file: rewrite in place, never supersede.
        $willSupersede = filled($previousTokenToArchive)
            && filled($quotation->issued_pdf_path)
            && filled($quotation->issued_pdf_hash)
            && ! hash_equals((string) ($quotation->content_checksum ?? ''), $contentChecksum);

        $previousPath = $quotation->issued_pdf_path;
        $previousHash = $quotation->issued_pdf_hash;
        $previousAt = $quotation->issued_pdf_at;

        $staging = $path.'.staging-'.bin2hex(random_bytes(4));
        if (! PrivateStorage::put($diskName, $staging, $binary)) {
            throw new RuntimeException('Failed to write issued quotation PDF staging file.');
        }

        try {
            DB::transaction(function () use (
                $quotation,
                $hash,
                $path,
                $contentChecksum,
                $willSupersede,
                $previousPath,
                $previousHash,
                $previousTokenToArchive,
                $previousAt
            ) {
                if ($willSupersede && filled($previousTokenToArchive)) {
                    $newToken = (string) $quotation->verification_token;
                    if ($newToken === '' || hash_equals($newToken, (string) $previousTokenToArchive)) {
                        $newToken = self::newToken();
                        $quotation->verification_token = $newToken;
                    }

                    $archivedRevision = self::revisionFromIssuedPath((string) $previousPath)
                        ?? max(1, (int) $quotation->revision_number - 1);

                    // Avoid duplicate archive rows for the same token (retry / race).
                    $existingArchive = QuotationIssuedArchive::query()
                        ->where('verification_token', $previousTokenToArchive)
                        ->first();

                    if (! $existingArchive) {
                        QuotationIssuedArchive::query()->create([
                            'organization_id' => $quotation->organization_id,
                            'quotation_id' => $quotation->id,
                            'revision_number' => $archivedRevision,
                            'verification_token' => $previousTokenToArchive,
                            'issued_pdf_path' => $previousPath,
                            'issued_pdf_hash' => $previousHash,
                            'content_checksum' => $quotation->getOriginal('content_checksum'),
                            'issued_pdf_at' => $previousAt,
                            'superseded_at' => now(),
                            'superseded_by_token' => $newToken,
                            'status' => 'superseded',
                        ]);
                    }

                    $quotation->forceFill([
                        'verification_token' => $newToken,
                        'superseded_at' => null,
                        'superseded_by_token' => null,
                        'verification_revoked_at' => null,
                        'verification_revoked_by' => null,
                        'verification_revoke_reason' => null,
                        'verification_revoke_note' => null,
                    ]);
                } elseif (! filled($quotation->verification_token)) {
                    $quotation->forceFill(['verification_token' => self::newToken()]);
                }

                $quotation->timestamps = false;
                $quotation->forceFill([
                    'issued_pdf_path' => $path,
                    'issued_pdf_hash' => $hash,
                    'issued_pdf_at' => ($willSupersede || blank($quotation->issued_pdf_at)) ? now() : $quotation->issued_pdf_at,
                    'content_checksum' => $contentChecksum,
                ])->saveQuietly();
                $quotation->timestamps = true;
            });

            $finalBinary = $disk->get($staging);
            if (! is_string($finalBinary) || $finalBinary === '') {
                throw new RuntimeException('Issued quotation PDF staging file is unreadable.');
            }
            if (! PrivateStorage::put($diskName, $path, $finalBinary)) {
                throw new RuntimeException('Failed to write issued quotation PDF.');
            }
            $disk->delete($staging);
        } catch (\Throwable $e) {
            $disk->delete($staging);
            throw $e;
        }

        return [
            'reused' => false,
            'superseded' => $willSupersede,
            'path' => $path,
            'hash' => $hash,
        ];
    }

    public static function revisionFromIssuedPath(string $path): ?int
    {
        if (preg_match('/-rev(\d+)\.pdf$/i', $path, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    public static function issuedPdfAbsolutePath(Quotation $quotation, ?QuotationIssuedArchive $archive = null): ?string
    {
        $relative = $archive?->issued_pdf_path ?? $quotation->issued_pdf_path;
        if (! filled($relative)) {
            return null;
        }

        $diskName = self::issuedPdfDisk();
        $disk = Storage::disk($diskName);

        if (! $disk->exists((string) $relative)) {
            return null;
        }

        $path = $disk->path((string) $relative);
        $real = realpath($path);
        $root = realpath($disk->path(''));

        if ($real === false || $root === false || ! is_file($real)) {
            return null;
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! str_starts_with($real, $rootPrefix) && $real !== $root) {
            return null;
        }

        return $real;
    }

    /**
     * @return array{ok: bool, reason: ?string, path: ?string, title: ?string}
     */
    public static function verifyIssuedPdfIntegrity(Quotation $quotation, ?QuotationIssuedArchive $archive = null): array
    {
        $path = self::issuedPdfAbsolutePath($quotation, $archive);
        if ($path === null) {
            return [
                'ok' => false,
                'reason' => 'missing_file',
                'path' => null,
                'title' => 'Document unavailable',
            ];
        }

        $storedHash = (string) ($archive?->issued_pdf_hash ?? $quotation->issued_pdf_hash ?? '');
        if ($storedHash === '' || strlen($storedHash) !== 64) {
            return [
                'ok' => false,
                'reason' => 'missing_hash',
                'path' => null,
                'title' => 'Document integrity check failed',
            ];
        }

        $actualHash = hash_file('sha256', $path);
        if ($actualHash === false || ! hash_equals($storedHash, $actualHash)) {
            return [
                'ok' => false,
                'reason' => 'hash_mismatch',
                'path' => null,
                'title' => 'Document integrity check failed',
            ];
        }

        return [
            'ok' => true,
            'reason' => null,
            'path' => $path,
            'title' => null,
        ];
    }

    public static function revoke(
        Quotation $quotation,
        int $userId,
        string $reason,
        ?string $internalNote = null
    ): Quotation {
        if ($quotation->verification_revoked_at) {
            throw new \InvalidArgumentException('This quotation verification is already revoked.');
        }

        if (! filled($quotation->issued_pdf_path) && ! filled($quotation->issued_pdf_hash)) {
            throw new \InvalidArgumentException('Only issued quotations can be revoked.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('A revocation reason is required.');
        }

        $quotation->forceFill([
            'verification_revoked_at' => now(),
            'verification_revoked_by' => $userId,
            'verification_revoke_reason' => Str::limit($reason, 500, ''),
            'verification_revoke_note' => $internalNote !== null ? trim($internalNote) : null,
        ])->save();

        return $quotation->fresh();
    }

    public static function maskCustomerName(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return 'Confidential Client';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        if (count($parts) === 1) {
            return Str::mask($parts[0], '*', 1, max(strlen($parts[0]) - 2, 0));
        }

        $first = $parts[0];
        $last = end($parts);

        return $first.' '.Str::mask((string) $last, '*', 1);
    }

    public static function companyName(Quotation $quotation): string
    {
        $org = Organization::query()->find($quotation->organization_id);

        return $org?->name ?? 'Alektra Renewable';
    }
}
