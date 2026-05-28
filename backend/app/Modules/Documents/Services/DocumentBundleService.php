<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Constants\DocumentCategories;
use App\Modules\Documents\Models\Document;
use App\Modules\Projects\Models\Project;
use App\Support\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class DocumentBundleService
{
    public function __construct(
        protected DocumentStorageService $storage,
    ) {}

    /**
     * @return array{token: string, filename: string, document_count: int, bundle_type: string}
     */
    public function generateBundle(Project $project, string $type, int $userId): array
    {
        $allowed = ['handover', 'net_metering', 'engineering', 'warranty', 'client_delivery'];

        if (! in_array($type, $allowed, true)) {
            throw new \InvalidArgumentException('Invalid bundle type.');
        }

        $categories = DocumentCategories::bundleCategories()[$type] ?? [];

        $documents = Document::query()
            ->where('project_id', $project->id)
            ->whereIn('category', $categories)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->orderBy('category')
            ->get();

        if ($documents->isEmpty()) {
            throw new RuntimeException('No documents found for this bundle type.');
        }

        $token = (string) Str::uuid();
        $filename = "{$project->project_code}-{$type}-".now()->format('Ymd-His').'.zip';
        $relativePath = "bundles/{$project->organization_id}/{$project->id}/{$token}.zip";
        $disk = $this->storage->resolveDisk();
        $absolutePath = Storage::disk($disk)->path($relativePath);

        $directory = dirname($absolutePath);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create bundle archive.');
        }

        $manifestEntries = [];

        foreach ($documents as $document) {
            $filePath = Storage::disk($document->disk)->path($document->path);

            if (! file_exists($filePath)) {
                continue;
            }

            $entryName = $this->bundleEntryName($document);
            $zip->addFile($filePath, $entryName);

            $manifestEntries[] = [
                'name' => $document->name,
                'filename' => $entryName,
                'category' => $document->category,
                'version' => $document->current_version,
                'size_bytes' => $document->size_bytes,
            ];
        }

        $manifestPdf = $this->generateManifestPdf($project, $type, $manifestEntries);
        $zip->addFromString('manifest.pdf', $manifestPdf);
        $zip->close();

        Cache::put("doc_bundle:{$token}", [
            'path' => $relativePath,
            'disk' => $disk,
            'filename' => $filename,
            'project_id' => $project->id,
            'organization_id' => $project->organization_id,
            'user_id' => $userId,
        ], now()->addHours(24));

        return [
            'token' => $token,
            'filename' => $filename,
            'document_count' => count($manifestEntries),
            'bundle_type' => $type,
        ];
    }

    /**
     * @return array{path: string, disk: string, filename: string}|null
     */
    public function resolveDownload(string $token, int $orgId): ?array
    {
        $cached = Cache::get("doc_bundle:{$token}");

        if (! $cached || ($cached['organization_id'] ?? null) !== $orgId) {
            return null;
        }

        return $cached;
    }

    /** @param  list<array<string, mixed>>  $entries */
    protected function generateManifestPdf(Project $project, string $type, array $entries): string
    {
        return PdfRenderer::configure(Pdf::loadView('pdf.document-bundle-manifest', [
            'project' => $project,
            'bundleType' => $type,
            'entries' => $entries,
            'generatedAt' => now(),
        ]))->output();
    }

    protected function bundleEntryName(Document $document): string
    {
        $category = $document->category ?: 'general';
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $document->original_filename) ?: 'file';

        return "{$category}/{$safeName}";
    }
}
