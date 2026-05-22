<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class DocumentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'folder_id' => $this->folder_id,
            'folder' => new DocumentFolderResource($this->whenLoaded('folder')),
            'name' => $this->name,
            'original_filename' => $this->original_filename,
            'category' => $this->category,
            'category_label' => $this->category
                ? (\App\Modules\Documents\Constants\DocumentCategories::labels()[$this->category] ?? $this->category)
                : null,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'current_version' => $this->current_version,
            'drawing_status' => $this->drawing_status,
            'revision_label' => $this->revision_label,
            'project_stage_id' => $this->project_stage_id,
            'link_type' => $this->link_type,
            'link_id' => $this->link_id,
            'visibility' => $this->visibility,
            'is_archived' => $this->is_archived,
            'download_count' => $this->download_count,
            'metadata' => $this->metadata,
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('tag')),
            'uploader' => $this->whenLoaded('uploader'),
            'current_version_record' => new DocumentVersionResource($this->whenLoaded('currentVersion')),
            'download_url' => $this->when(
                $request->routeIs('*.show') || $request->boolean('with_download_url'),
                fn () => app(\App\Modules\Documents\Services\DocumentStorageService::class)
                    ->signedDownloadUrl($this->resource)
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
