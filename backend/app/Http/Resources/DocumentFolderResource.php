<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class DocumentFolderResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->category,
            'sort_order' => $this->sort_order,
            'children' => DocumentFolderResource::collection($this->whenLoaded('children')),
            'documents_count' => $this->whenCounted('documents'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
