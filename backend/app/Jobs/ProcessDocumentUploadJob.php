<?php

namespace App\Jobs;

use App\Modules\Documents\Models\Document;
use App\Services\OrganizationStorageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessDocumentUploadJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $documentId,
        public int $organizationId,
    ) {}

    public function handle(OrganizationStorageService $storageService): void
    {
        $document = Document::query()
            ->where('organization_id', $this->organizationId)
            ->findOrFail($this->documentId);

        if ($document->hash && ! $storageService->verifyIntegrity($document->disk, $document->path, $document->hash)) {
            Log::channel('jobs')->warning('Document integrity check failed', [
                'document_id' => $document->id,
                'organization_id' => $this->organizationId,
            ]);

            throw new \RuntimeException('Document integrity verification failed.');
        }

        ProcessDocumentOcrJob::dispatch($this->documentId, $this->organizationId);
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('jobs')->error('ProcessDocumentUploadJob failed', [
            'document_id' => $this->documentId,
            'organization_id' => $this->organizationId,
            'error' => $exception->getMessage(),
        ]);
    }
}
