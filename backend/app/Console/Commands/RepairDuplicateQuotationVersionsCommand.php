<?php

namespace App\Console\Commands;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationIssuedArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repair accidental duplicate issued archives created by unstable checksum /
 * preview-persist bugs (identical content_checksum + PDF hash).
 *
 * Example:
 *   php artisan quotations:repair-duplicate-versions --dry-run
 *   php artisan quotations:repair-duplicate-versions --apply
 */
class RepairDuplicateQuotationVersionsCommand extends Command
{
    protected $signature = 'quotations:repair-duplicate-versions
                            {--dry-run : Report only (default)}
                            {--apply : Apply repairs}
                            {--quotation= : Limit to a quotation id}';

    protected $description = 'Restore canonical issued quotation versions when identical duplicates were archived accidentally';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $dryRun = ! $apply || (bool) $this->option('dry-run');
        if ($apply) {
            $dryRun = false;
        }

        $this->info($dryRun ? 'Dry run — no changes will be written.' : 'Applying repairs…');

        $query = Quotation::query()->withoutGlobalScope('organization');
        if ($this->option('quotation')) {
            $query->whereKey((int) $this->option('quotation'));
        }

        $repaired = 0;
        $skipped = 0;

        $query->orderBy('id')->chunkById(50, function ($quotations) use (&$repaired, &$skipped, $dryRun) {
            foreach ($quotations as $quotation) {
                $result = $this->repairQuotation($quotation, $dryRun);
                if ($result === 'repaired') {
                    $repaired++;
                } elseif ($result === 'skipped') {
                    $skipped++;
                }
            }
        });

        $this->info("Repaired: {$repaired}; skipped (genuine/no-op): {$skipped}");

        return self::SUCCESS;
    }

    protected function repairQuotation(Quotation $quotation, bool $dryRun): string
    {
        $archives = QuotationIssuedArchive::query()
            ->withoutGlobalScope('organization')
            ->where('quotation_id', $quotation->id)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'superseded');
            })
            ->orderBy('id')
            ->get();

        if ($archives->isEmpty()) {
            return 'none';
        }

        $currentChecksum = (string) ($quotation->content_checksum ?? '');
        $currentHash = (string) ($quotation->issued_pdf_hash ?? '');
        $currentToken = (string) ($quotation->verification_token ?? '');

        // False supersede pattern: archive has same checksum+hash as current issued row.
        $duplicates = $archives->filter(function (QuotationIssuedArchive $archive) use ($currentChecksum, $currentHash) {
            if ($currentChecksum === '' || $currentHash === '') {
                return false;
            }
            $archiveChecksum = (string) ($archive->content_checksum ?? '');
            $archiveHash = (string) ($archive->issued_pdf_hash ?? '');

            // Prefer explicit checksum match; fall back to identical PDF hash only.
            if ($archiveChecksum !== '' && hash_equals($currentChecksum, $archiveChecksum)
                && hash_equals($currentHash, $archiveHash)) {
                return true;
            }

            return $archiveChecksum === '' && hash_equals($currentHash, $archiveHash);
        });

        if ($duplicates->isEmpty()) {
            return 'skipped';
        }

        // Choose the earliest archive as the original valid issuance when hashes match current.
        /** @var QuotationIssuedArchive $original */
        $original = $duplicates->sortBy('id')->first();

        $this->line(sprintf(
            'Quotation #%d (%s): %d duplicate archive(s); restoring token %s…',
            $quotation->id,
            $quotation->quotation_number,
            $duplicates->count(),
            substr((string) $original->verification_token, 0, 8).'…'
        ));

        if ($dryRun) {
            return 'repaired';
        }

        DB::transaction(function () use ($quotation, $original, $duplicates, $currentToken) {
            foreach ($duplicates as $archive) {
                $archive->forceFill([
                    'status' => 'invalid_duplicate',
                    'superseded_by_token' => $archive->superseded_by_token ?: $currentToken,
                ])->save();
            }

            // Restore the original QR token as the live verification token when hashes match.
            $quotation->timestamps = false;
            $quotation->forceFill([
                'verification_token' => $original->verification_token,
                'issued_pdf_path' => $original->issued_pdf_path ?: $quotation->issued_pdf_path,
                'issued_pdf_hash' => $original->issued_pdf_hash ?: $quotation->issued_pdf_hash,
                'issued_pdf_at' => $original->issued_pdf_at ?: $quotation->issued_pdf_at,
                'content_checksum' => $original->content_checksum ?: $quotation->content_checksum,
                'superseded_at' => null,
                'superseded_by_token' => null,
            ])->saveQuietly();
            $quotation->timestamps = true;

            // Keep a breadcrumb archive of the accidental "newer" token if it differs.
            if ($currentToken !== '' && $currentToken !== $original->verification_token) {
                $exists = QuotationIssuedArchive::query()
                    ->withoutGlobalScope('organization')
                    ->where('verification_token', $currentToken)
                    ->exists();

                if (! $exists) {
                    QuotationIssuedArchive::query()->create([
                        'organization_id' => $quotation->organization_id,
                        'quotation_id' => $quotation->id,
                        'revision_number' => (int) $quotation->revision_number,
                        'verification_token' => $currentToken,
                        'issued_pdf_path' => (string) $quotation->issued_pdf_path,
                        'issued_pdf_hash' => (string) $quotation->issued_pdf_hash,
                        'content_checksum' => $quotation->content_checksum,
                        'issued_pdf_at' => $quotation->issued_pdf_at,
                        'superseded_at' => now(),
                        'superseded_by_token' => $original->verification_token,
                        'status' => 'invalid_duplicate',
                    ]);
                }
            }
        });

        return 'repaired';
    }
}
