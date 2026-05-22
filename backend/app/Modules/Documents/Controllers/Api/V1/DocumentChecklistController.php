<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectDocumentChecklistResource;
use App\Modules\Documents\Models\ProjectDocumentChecklist;
use App\Modules\Documents\Services\DocumentChecklistService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentChecklistController extends ApiController
{
    public function __construct(
        protected DocumentChecklistService $checklists,
    ) {}

    public function netMetering(Project $project): JsonResponse
    {
        $items = $this->checklists->listNetMetering($project);

        return $this->success(ProjectDocumentChecklistResource::collection($items));
    }

    public function updateItem(Request $request, Project $project, ProjectDocumentChecklist $checklist): JsonResponse
    {
        if ($checklist->project_id !== $project->id) {
            return $this->error('Checklist item does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'status' => ['nullable', 'in:missing,uploaded,submitted,approved,rejected,expired'],
            'document_id' => ['nullable', 'exists:documents,id'],
            'expiry_date' => ['nullable', 'date'],
            'submitted_at' => ['nullable', 'date'],
            'approved_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $item = $this->checklists->updateItem($checklist, $validated);

        return $this->success(new ProjectDocumentChecklistResource($item));
    }
}
