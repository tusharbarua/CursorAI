<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class DocumentCommentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user'),
            'body' => $this->body,
            'markup_data' => $this->markup_data,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
