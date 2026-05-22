<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class MediaAlbumResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'album_type' => $this->album_type,
            'title' => $this->title,
            'description' => $this->description,
            'captured_date' => $this->captured_date?->format('Y-m-d'),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'document_id' => $item->document_id,
                'caption' => $item->caption,
                'comparison_role' => $item->comparison_role,
                'sort_order' => $item->sort_order,
                'document' => $item->relationLoaded('document') && $item->document
                    ? new DocumentResource($item->document)
                    : null,
            ])),
            'items_count' => $this->whenCounted('items'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
