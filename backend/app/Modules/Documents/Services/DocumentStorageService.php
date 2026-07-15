<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Core\Models\Organization;
use App\Services\AuditService;
use App\Services\OrganizationStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class DocumentStorageService
{
    public function __construct(
        protected OrganizationStorageService $organizationStorage,
    ) {}

    public function resolveDisk(?string $mimeType = null): string
    {
        if ($mimeType && str_starts_with($mimeType, 'image/')) {
            return 'images';
        }

        return 'documents';
    }

    /**
     * @return array{disk: string, path: string, hash: string, size_bytes: int, mime_type: string|null, original_filename: string}
     */
    public function upload(UploadedFile $file, int $orgId, string $path): array
    {
        $organization = Organization::query()->findOrFail($orgId);
        $sizeBytes = (int) $file->getSize();

        $this->organizationStorage->assertCanStore($organization, $sizeBytes);

        $disk = $this->resolveDisk($file->getMimeType());
        $hash = hash_file('sha256', $file->getRealPath()) ?: hash('sha256', $file->getContent());
        $directory = trim("{$orgId}/{$path}", '/');
        $storedPath = Storage::disk($disk)->putFile($directory, $file);

        if ($storedPath === false) {
            throw new RuntimeException('Failed to store uploaded file.');
        }

        $this->organizationStorage->incrementUsage($orgId, $sizeBytes);

        return [
            'disk' => $disk,
            'path' => $storedPath,
            'hash' => $hash,
            'size_bytes' => $sizeBytes,
            'mime_type' => $file->getMimeType(),
            'original_filename' => $file->getClientOriginalName(),
        ];
    }

    /**
     * @return array{disk: string, path: string, hash: string, size_bytes: int, mime_type: string|null, original_filename: string}
     */
    public function storeVersion(UploadedFile $file, Document $document): array
    {
        $path = "projects/{$document->project_id}/{$document->id}/versions";

        return $this->upload($file, $document->organization_id, $path);
    }

    public function delete(Document $document): Document
    {
        $document->delete();

        return $document;
    }

    public function restore(Document $document): Document
    {
        $document->restore();

        return $document;
    }

    public function signedDownloadUrl(Document $document, ?int $minutes = null): string
    {
        $minutes ??= (int) config('security.document_signed_url_minutes', 15);
        $disk = Storage::disk($document->disk);
        $driver = config("filesystems.disks.{$document->disk}.driver");

        if ($driver === 's3' && method_exists($disk, 'temporaryUrl')) {
            try {
                return $disk->temporaryUrl($document->path, now()->addMinutes($minutes));
            } catch (RuntimeException) {
                // Fall through to signed app route for local disks.
            }
        }

        return URL::temporarySignedRoute(
            'documents.signed-download',
            now()->addMinutes($minutes),
            ['document' => $document->id]
        );
    }

    public function streamContents(Document $document): mixed
    {
        return Storage::disk($document->disk)->readStream($document->path);
    }

    public function exists(Document $document): bool
    {
        return Storage::disk($document->disk)->exists($document->path);
    }

    public function deleteVersionFile(DocumentVersion $version): void
    {
        if (Storage::disk($version->disk)->exists($version->path)) {
            Storage::disk($version->disk)->delete($version->path);
            $this->organizationStorage->decrementUsage($version->organization_id, (int) $version->size_bytes);
        }
    }

    public function logAccess(Document $document, string $action): void
    {
        AuditService::logDocumentAccess($document, $action);
    }
}
