<?php

namespace App\Jobs;

use App\Modules\Documents\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessDocumentOcrJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(
        public int $documentId,
        public int $organizationId,
    ) {}

    public function handle(): void
    {
        $document = Document::query()
            ->where('organization_id', $this->organizationId)
            ->find($this->documentId);

        if (! $document) {
            return;
        }

        Log::channel('jobs')->info('OCR hook ready for document', [
            'document_id' => $document->id,
            'organization_id' => $this->organizationId,
            'mime_type' => $document->mime_type,
        ]);
    }
}
