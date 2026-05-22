<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectBomResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\ProjectBomService;
use App\Modules\Solar\Models\ProjectBom;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectBomController extends ApiController
{
    public function __construct(
        protected ProjectBomService $boms
    ) {}

    public function index(Project $project): JsonResponse
    {
        $items = $this->boms->listForProject($project);

        return $this->success(ProjectBomResource::collection($items));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'quotation_id' => 'nullable|exists:quotations,id',
            'version' => 'nullable|string|max:10',
        ]);

        $bom = $this->boms->create($project, $request->user()->id, $validated);

        return $this->created(new ProjectBomResource($bom));
    }

    public function approve(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        try {
            $bom = $this->boms->approve($bom, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(new ProjectBomResource($bom));
    }

    public function reserve(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
        ]);

        try {
            $bom = $this->boms->reserveStock($bom, $request->user()->id, (int) $validated['warehouse_id']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(new ProjectBomResource($bom), 'Stock reserved');
    }
}
