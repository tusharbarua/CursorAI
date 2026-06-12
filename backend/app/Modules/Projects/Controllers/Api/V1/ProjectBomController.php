<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectBomResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\ProjectBomService;
use App\Modules\Solar\Models\ProjectBom;
use App\Support\ProjectWorkflowAuthorization;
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
        if (! ProjectWorkflowAuthorization::canManageBomDraft($request->user(), $project)) {
            return $this->error('You are not allowed to create BOM for this project.', 403);
        }

        $validated = $request->validate([
            'quotation_id' => 'nullable|exists:quotations,id',
            'version' => 'nullable|string|max:10',
        ]);

        $bom = $this->boms->create($project, $request->user()->id, $validated);

        return $this->created(new ProjectBomResource($bom));
    }

    public function syncItems(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canManageBomDraft($request->user(), $project)) {
            return $this->error('You are not allowed to edit BOM for this project.', 403);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string|max:500',
            'items.*.required_quantity' => 'nullable|numeric|min:0',
            'items.*.quantity' => 'nullable|numeric|min:0',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.remarks' => 'nullable|string|max:1000',
        ]);

        try {
            $bom = $this->boms->syncItems($bom, $validated['items'], $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectBomResource($bom), 'BOM items saved');
    }

    public function submit(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        try {
            $bom = $this->boms->submit($bom, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectBomResource($bom), 'BOM submitted');
    }

    public function approve(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveBom($request->user())) {
            return $this->error('Only Super Admin or Director can approve BOM.', 403);
        }

        $bom->load('project');

        try {
            $bom = $this->boms->approve($bom, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectBomResource($bom), 'BOM approved');
    }

    public function reject(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveBom($request->user())) {
            return $this->error('Only Super Admin or Director can reject BOM.', 403);
        }

        $validated = $request->validate(['reason' => 'required|string|max:2000']);

        try {
            $bom = $this->boms->reject($bom, $request->user()->id, $validated['reason']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectBomResource($bom), 'BOM rejected');
    }

    public function reopen(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveBom($request->user())) {
            return $this->error('Only Super Admin or Director can reopen BOM.', 403);
        }

        $bom->load('project');

        try {
            $bom = $this->boms->reopen($bom, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectBomResource($bom), 'BOM reopened for editing');
    }

    public function costing(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canViewBomCosting($request->user())) {
            return $this->error('BOM costing is restricted.', 403);
        }

        $costing = $this->boms->getOrCreateCosting($bom);

        return $this->success($costing->load(['items.product', 'items.bomItem']));
    }

    public function saveCosting(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canManageBomCosting($request->user())) {
            return $this->error('BOM costing is restricted.', 403);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string|max:500',
            'items.*.quantity' => 'required|numeric|min:0',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.project_bom_item_id' => 'nullable|exists:project_bom_items,id',
            'items.*.product_id' => 'nullable|exists:products,id',
        ]);

        try {
            $costing = $this->boms->saveCosting($bom, $validated['items']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($costing->load(['items.product']), 'BOM costing saved');
    }

    public function finalizeCosting(Request $request, Project $project, ProjectBom $bom): JsonResponse
    {
        if ($bom->project_id !== $project->id) {
            return $this->error('BOM does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canManageBomCosting($request->user())) {
            return $this->error('BOM costing is restricted.', 403);
        }

        $bom->load('project');

        try {
            $costing = $this->boms->finalizeCosting($bom, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($costing->load(['items.product']), 'BOM costing finalized');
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
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectBomResource($bom), 'Stock reserved');
    }
}
