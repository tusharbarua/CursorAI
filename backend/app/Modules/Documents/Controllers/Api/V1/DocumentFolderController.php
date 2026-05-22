<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DocumentFolderResource;
use App\Modules\Documents\Constants\DocumentCategories;
use App\Modules\Documents\Models\DocumentFolder;
use App\Modules\Documents\Services\ProjectDocumentService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DocumentFolderController extends ApiController
{
    public function __construct(
        protected ProjectDocumentService $documents,
    ) {}

    public function index(Project $project): JsonResponse
    {
        $this->documents->ensureProjectFolders($project);

        $folders = DocumentFolder::query()
            ->where('project_id', $project->id)
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->withCount('documents')])
            ->withCount('documents')
            ->orderBy('sort_order')
            ->get();

        return $this->success(DocumentFolderResource::collection($folders));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'exists:document_folders,id'],
            'category' => ['nullable', 'string', 'in:'.implode(',', DocumentCategories::all())],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slug = Str::slug($validated['name']);

        $folder = DocumentFolder::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => $validated['name'],
            'slug' => $slug,
            'category' => $validated['category'] ?? $slug,
            'folderable_type' => Project::class,
            'folderable_id' => $project->id,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        return $this->created(new DocumentFolderResource($folder));
    }
}
