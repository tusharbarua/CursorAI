<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class DocumentVersionResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'version_number' => $this->version_number,
            'original_filename' => $this->original_filename,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'hash' => $this->hash,
            'change_notes' => $this->change_notes,
            'is_current' => $this->is_current,
            'uploader' => $this->whenLoaded('uploader'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
