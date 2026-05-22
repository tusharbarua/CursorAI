<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class DocumentVersionService
{
    public function __construct(
        protected DocumentStorageService $storage,
        protected ProjectDocumentService $projectDocuments,
    ) {}

    public function listVersions(Document $document): Collection
    {
        return $document->versions()->with('uploader')->get();
    }

    public function addVersion(Document $document, UploadedFile $file, int $userId, ?string $changeNotes = null): DocumentVersion
    {
        $stored = $this->storage->storeVersion($file, $document);
        $nextVersion = ($document->current_version ?? 0) + 1;

        DocumentVersion::query()
            ->where('document_id', $document->id)
            ->update(['is_current' => false]);

        $version = DocumentVersion::create([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'version_number' => $nextVersion,
            'disk' => $stored['disk'],
            'path' => $stored['path'],
            'original_filename' => $stored['original_filename'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'hash' => $stored['hash'],
            'change_notes' => $changeNotes,
            'is_current' => true,
            'uploaded_by' => $userId,
        ]);

        $document->update([
            'current_version' => $nextVersion,
            'disk' => $stored['disk'],
            'path' => $stored['path'],
            'original_filename' => $stored['original_filename'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'hash' => $stored['hash'],
        ]);

        $this->projectDocuments->recordActivity($document, $userId, 'version_added', [
            'version_number' => $nextVersion,
        ]);

        return $version->load('uploader');
    }

    public function restoreVersion(Document $document, DocumentVersion $version, int $userId): Document
    {
        if ($version->document_id !== $document->id) {
            throw new \InvalidArgumentException('Version does not belong to this document.');
        }

        DocumentVersion::query()
            ->where('document_id', $document->id)
            ->update(['is_current' => false]);

        $version->update(['is_current' => true]);

        $document->update([
            'current_version' => $version->version_number,
            'disk' => $version->disk,
            'path' => $version->path,
            'original_filename' => $version->original_filename,
            'mime_type' => $version->mime_type,
            'size_bytes' => $version->size_bytes,
            'hash' => $version->hash,
        ]);

        $this->projectDocuments->recordActivity($document, $userId, 'restored', [
            'version_number' => $version->version_number,
        ]);

        return $document->fresh(['currentVersion', 'uploader']);
    }
}
