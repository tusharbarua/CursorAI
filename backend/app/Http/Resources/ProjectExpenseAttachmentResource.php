<?php

namespace App\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class ProjectExpenseAttachmentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_file_name' => $this->original_file_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'uploaded_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
