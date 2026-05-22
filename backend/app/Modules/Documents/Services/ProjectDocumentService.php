<?php

namespace App\Modules\Documents\Services;

use App\Jobs\ProcessDocumentUploadJob;
use App\Modules\Documents\Constants\DocumentCategories;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentActivityLog;
use App\Modules\Documents\Models\DocumentFolder;
use App\Modules\Documents\Models\DocumentTag;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Models\ProjectDocument;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProjectDocumentService
{
    public function __construct(
        protected DocumentStorageService $storage,
        protected DocumentChecklistService $checklists,
    ) {}

    public function ensureProjectFolders(Project $project): Collection
    {
        $folders = collect();
        $sort = 0;

        foreach (DocumentCategories::labels() as $slug => $label) {
            if (DocumentCategories::isNetMeteringCategory($slug)) {
                continue;
            }

            $folder = DocumentFolder::firstOrCreate(
                [
                    'organization_id' => $project->organization_id,
                    'project_id' => $project->id,
                    'slug' => $slug,
                ],
                [
                    'name' => $label,
                    'category' => $slug,
                    'folderable_type' => Project::class,
                    'folderable_id' => $project->id,
                    'sort_order' => $sort++,
                ]
            );

            $folders->push($folder);
        }

        return $folders;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, mixed>  $meta
     * @return Collection<int, Document>
     */
    public function upload(Project $project, int $userId, array $files, array $meta = []): Collection
    {
        $this->ensureProjectFolders($project);

        $uploaded = collect();

        foreach ($files as $index => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $fileMeta = is_array($meta['files'][$index] ?? null) ? $meta['files'][$index] : $meta;
            $category = $fileMeta['category'] ?? $meta['category'] ?? null;
            $folderId = $fileMeta['folder_id'] ?? $meta['folder_id'] ?? null;

            if (! $folderId && $category) {
                $folder = DocumentFolder::query()
                    ->where('project_id', $project->id)
                    ->where('slug', $category)
                    ->first();
                $folderId = $folder?->id;
            }

            $name = $fileMeta['name'] ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $storagePath = "projects/{$project->id}/".Str::slug($category ?: 'general');

            $stored = $this->storage->upload($file, $project->organization_id, $storagePath);

            $document = Document::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'folder_id' => $folderId,
                'name' => $name,
                'original_filename' => $stored['original_filename'],
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'mime_type' => $stored['mime_type'],
                'size_bytes' => $stored['size_bytes'],
                'hash' => $stored['hash'],
                'current_version' => 1,
                'category' => $category,
                'project_stage_id' => $fileMeta['project_stage_id'] ?? $meta['project_stage_id'] ?? null,
                'drawing_status' => $fileMeta['drawing_status'] ?? $meta['drawing_status'] ?? null,
                'revision_label' => $fileMeta['revision_label'] ?? $meta['revision_label'] ?? null,
                'link_type' => $fileMeta['link_type'] ?? $meta['link_type'] ?? null,
                'link_id' => $fileMeta['link_id'] ?? $meta['link_id'] ?? null,
                'visibility' => $fileMeta['visibility'] ?? $meta['visibility'] ?? 'team',
                'search_text' => $this->buildSearchText($name, $stored['original_filename'], $category, $fileMeta['tags'] ?? $meta['tags'] ?? []),
                'metadata' => $fileMeta['metadata'] ?? $meta['metadata'] ?? null,
                'uploaded_by' => $userId,
            ]);

            DocumentVersion::create([
                'organization_id' => $project->organization_id,
                'document_id' => $document->id,
                'version_number' => 1,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'original_filename' => $stored['original_filename'],
                'mime_type' => $stored['mime_type'],
                'size_bytes' => $stored['size_bytes'],
                'hash' => $stored['hash'],
                'is_current' => true,
                'uploaded_by' => $userId,
            ]);

            $this->syncTags($document, $fileMeta['tags'] ?? $meta['tags'] ?? []);
            $this->syncProjectDocument($project, $document, [
                'category' => $category,
                'project_stage_id' => $document->project_stage_id,
                'link_type' => $document->link_type,
                'link_id' => $document->link_id,
            ]);
            $this->recordActivity($document, $userId, 'uploaded');

            if ($category && DocumentCategories::isNetMeteringCategory($category)) {
                $this->checklists->syncFromDocuments($project, $document, $category);
            }

            $uploaded->push($document->load(['folder', 'tags', 'uploader', 'currentVersion']));

            ProcessDocumentUploadJob::dispatch($document->id, $project->organization_id);
        }

        return $uploaded;
    }

    public function listForProject(Project $project, array $filters = []): Collection
    {
        $query = Document::query()
            ->where('project_id', $project->id)
            ->with(['folder', 'tags', 'uploader', 'currentVersion']);

        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (isset($filters['folder_id'])) {
            $query->where('folder_id', $filters['folder_id']);
        }

        if (isset($filters['is_archived'])) {
            $query->where('is_archived', filter_var($filters['is_archived'], FILTER_VALIDATE_BOOLEAN));
        } else {
            $query->where('is_archived', false);
        }

        if ($search = $filters['search'] ?? $filters['q'] ?? null) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('original_filename', 'ilike', "%{$search}%")
                    ->orWhere('search_text', 'ilike', "%{$search}%");
            });
        }

        return $query->orderByDesc('created_at')->get();
    }

    public function search(int $orgId, array $filters = []): Collection
    {
        $query = Document::query()
            ->where('organization_id', $orgId)
            ->with(['project', 'folder', 'tags', 'uploader']);

        if ($projectId = $filters['project_id'] ?? null) {
            $query->where('project_id', $projectId);
        }

        if ($category = $filters['category'] ?? null) {
            $query->where('category', $category);
        }

        if ($search = $filters['q'] ?? $filters['search'] ?? null) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('original_filename', 'ilike', "%{$search}%")
                    ->orWhere('search_text', 'ilike', "%{$search}%");
            });
        }

        if ($tags = $filters['tags'] ?? null) {
            $tagList = is_array($tags) ? $tags : explode(',', (string) $tags);
            $query->whereHas('tags', fn ($q) => $q->whereIn('tag', $tagList));
        }

        if (isset($filters['is_archived'])) {
            $query->where('is_archived', filter_var($filters['is_archived'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query->orderByDesc('updated_at')->limit(100)->get();
    }

    public function archive(Document $document, int $userId): Document
    {
        $document->update(['is_archived' => true]);
        $this->recordActivity($document, $userId, 'archived');

        return $document->fresh();
    }

    public function restoreFromTrash(Document $document, int $userId): Document
    {
        $this->storage->restore($document);
        $this->recordActivity($document, $userId, 'restored_from_trash');

        return $document->fresh();
    }

    public function softDelete(Document $document, int $userId): Document
    {
        $this->storage->delete($document);
        $this->recordActivity($document, $userId, 'deleted');

        return $document;
    }

    public function syncProjectDocument(Project $project, Document $document, array $attrs = []): ProjectDocument
    {
        return ProjectDocument::updateOrCreate(
            ['document_id' => $document->id],
            array_merge([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'category' => $document->category,
                'project_stage_id' => $document->project_stage_id,
                'link_type' => $document->link_type,
                'link_id' => $document->link_id,
            ], $attrs)
        );
    }

    public function linkToEntity(Document $document, string $linkType, int $linkId, ?int $userId = null): Document
    {
        $document->update([
            'link_type' => $linkType,
            'link_id' => $linkId,
        ]);

        if ($document->projectDocument) {
            $document->projectDocument->update([
                'link_type' => $linkType,
                'link_id' => $linkId,
            ]);
        }

        if ($userId) {
            $this->recordActivity($document, $userId, 'uploaded', [
                'linked_to' => $linkType,
                'link_id' => $linkId,
            ]);
        }

        return $document->fresh();
    }

    public function recordActivity(Document $document, ?int $userId, string $action, array $metadata = []): DocumentActivityLog
    {
        return DocumentActivityLog::create([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'user_id' => $userId,
            'action' => $action,
            'metadata' => $metadata ?: null,
        ]);
    }

    public function incrementDownloadCount(Document $document, ?int $userId = null): Document
    {
        $document->increment('download_count');
        $this->recordActivity($document, $userId, 'downloaded');

        return $document->fresh();
    }

    /** @param  list<string>  $tags */
    protected function syncTags(Document $document, array $tags): void
    {
        foreach ($tags as $tag) {
            if (! is_string($tag) || $tag === '') {
                continue;
            }

            DocumentTag::firstOrCreate([
                'organization_id' => $document->organization_id,
                'document_id' => $document->id,
                'tag' => Str::lower($tag),
            ]);
        }
    }

    /** @param  list<string>  $tags */
    protected function buildSearchText(string $name, string $filename, ?string $category, array $tags): string
    {
        $parts = array_filter([$name, $filename, $category, ...$tags]);

        return Str::lower(implode(' ', $parts));
    }
}
