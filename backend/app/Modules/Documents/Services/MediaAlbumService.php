<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\ProjectMediaAlbum;
use App\Modules\Documents\Models\ProjectMediaAlbumItem;
use App\Modules\Projects\Models\Project;
use Illuminate\Support\Collection;

class MediaAlbumService
{
    public function listForProject(Project $project, array $filters = []): Collection
    {
        $query = $project->mediaAlbums()->with(['items.document', 'creator']);

        if ($type = $filters['album_type'] ?? null) {
            $query->where('album_type', $type);
        }

        return $query->orderByDesc('captured_date')->orderByDesc('created_at')->get();
    }

    public function create(Project $project, int $userId, array $data): ProjectMediaAlbum
    {
        return ProjectMediaAlbum::create(array_merge($data, [
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'created_by' => $userId,
        ]))->load(['items.document', 'creator']);
    }

    public function show(ProjectMediaAlbum $album): ProjectMediaAlbum
    {
        return $album->load(['items.document', 'creator', 'project']);
    }

    /**
     * @param  list<array{document_id: int, caption?: string, comparison_role?: string, sort_order?: int}>  $items
     */
    public function addItems(ProjectMediaAlbum $album, array $items): ProjectMediaAlbum
    {
        foreach ($items as $index => $itemData) {
            $document = Document::query()->findOrFail($itemData['document_id']);

            ProjectMediaAlbumItem::firstOrCreate(
                [
                    'project_media_album_id' => $album->id,
                    'document_id' => $document->id,
                ],
                [
                    'organization_id' => $album->organization_id,
                    'caption' => $itemData['caption'] ?? null,
                    'comparison_role' => $itemData['comparison_role'] ?? 'none',
                    'sort_order' => $itemData['sort_order'] ?? $index,
                ]
            );
        }

        return $this->show($album);
    }
}
