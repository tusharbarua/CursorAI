<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\DocumentVersionResource;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\DocumentVersionService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentVersionController extends ApiController
{
    public function __construct(
        protected DocumentVersionService $versions,
    ) {}

    public function index(Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $items = $this->versions->listVersions($document);

        return $this->success(DocumentVersionResource::collection($items));
    }

    public function store(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:51200'],
            'change_notes' => ['nullable', 'string'],
        ]);

        $version = $this->versions->addVersion(
            $document,
            $request->file('file'),
            (int) $request->user()->id,
            $validated['change_notes'] ?? null
        );

        return $this->created(new DocumentVersionResource($version));
    }

    public function restore(Request $request, Project $project, Document $document, DocumentVersion $version): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        try {
            $document = $this->versions->restoreVersion(
                $document,
                $version,
                (int) $request->user()->id
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 404);
        }

        return $this->success(new DocumentResource($document));
    }
}
