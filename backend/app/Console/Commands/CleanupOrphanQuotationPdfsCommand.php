<?php

namespace App\Console\Commands;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationIssuedArchive;
use App\Support\QuotationVerification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupOrphanQuotationPdfsCommand extends Command
{
    protected $signature = 'quotations:cleanup-orphan-pdfs
                            {--delete : Actually delete orphan files (dry-run by default)}
                            {--min-age-hours= : Only consider files older than this many hours}';

    protected $description = 'List or delete orphaned quotation issued PDFs not referenced by any quotation or archive';

    public function handle(): int
    {
        $diskName = QuotationVerification::issuedPdfDisk();
        $directory = QuotationVerification::issuedPdfDirectory();
        $delete = (bool) $this->option('delete');
        $minAgeHours = (int) ($this->option('min-age-hours') ?? config('quotation_verification.orphan_min_age_hours', 24));
        $cutoff = now()->subHours(max(0, $minAgeHours))->getTimestamp();

        $disk = Storage::disk($diskName);
        if (! $disk->exists($directory)) {
            $this->info("Directory [{$directory}] does not exist on disk [{$diskName}]. Nothing to do.");

            return self::SUCCESS;
        }

        $referenced = collect()
            ->merge(Quotation::withTrashed()->whereNotNull('issued_pdf_path')->pluck('issued_pdf_path'))
            ->merge(QuotationIssuedArchive::query()->pluck('issued_pdf_path'))
            ->filter()
            ->map(fn ($path) => ltrim(str_replace('\\', '/', (string) $path), '/'))
            ->unique()
            ->all();

        $referencedLookup = array_fill_keys($referenced, true);
        $candidates = [];
        $protected = 0;
        $skippedYoung = 0;

        foreach ($disk->allFiles($directory) as $file) {
            $normalized = ltrim(str_replace('\\', '/', $file), '/');

            // Only consider issued PDF paths under .../issued/
            if (! str_contains($normalized, '/issued/') || ! str_ends_with(strtolower($normalized), '.pdf')) {
                continue;
            }

            if (isset($referencedLookup[$normalized])) {
                $protected++;
                continue;
            }

            try {
                $lastModified = $disk->lastModified($normalized);
            } catch (\Throwable) {
                $lastModified = 0;
            }

            if ($lastModified > $cutoff) {
                $skippedYoung++;
                continue;
            }

            $candidates[] = $normalized;
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Referenced / protected', $protected],
                ['Skipped (too recent)', $skippedYoung],
                ['Orphan candidates', count($candidates)],
                ['Mode', $delete ? 'DELETE' : 'DRY-RUN'],
            ]
        );

        if ($candidates === []) {
            $this->info('No orphan PDFs found.');

            return self::SUCCESS;
        }

        foreach ($candidates as $candidate) {
            $this->line(($delete ? '[DELETE] ' : '[CANDIDATE] ').$candidate);
            if ($delete) {
                $disk->delete($candidate);
            }
        }

        $this->info($delete
            ? 'Deleted '.count($candidates).' orphan PDF(s).'
            : 'Dry-run complete. Re-run with --delete to remove candidates.');

        return self::SUCCESS;
    }
}
