<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectMaterialDispatchResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectMaterialDispatch;
use App\Modules\Projects\Services\ProjectMaterialDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectMaterialDispatchController extends ApiController
{
    public function __construct(
        protected ProjectMaterialDispatchService $dispatches
    ) {}

    public function index(Project $project): JsonResponse
    {
        $items = $this->dispatches->listForProject($project);

        return $this->success(ProjectMaterialDispatchResource::collection($items));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'dispatch_date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.project_bom_item_id' => 'nullable|exists:project_bom_items,id',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.serial_number' => 'nullable|string',
            'items.*.batch_number' => 'nullable|string',
        ]);

        $dispatch = $this->dispatches->create($project, $request->user()->id, $validated);

        return $this->created(new ProjectMaterialDispatchResource($dispatch));
    }

    public function dispatch(Request $request, Project $project, ProjectMaterialDispatch $dispatch): JsonResponse
    {
        if ($dispatch->project_id !== $project->id) {
            return $this->error('Dispatch does not belong to this project.', 404);
        }

        try {
            $dispatch = $this->dispatches->dispatch($dispatch, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(new ProjectMaterialDispatchResource($dispatch), 'Materials dispatched');
    }

    public function receive(Request $request, Project $project, ProjectMaterialDispatch $dispatch): JsonResponse
    {
        if ($dispatch->project_id !== $project->id) {
            return $this->error('Dispatch does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'received_by_name' => 'nullable|string|max:255',
            'signature_notes' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.id' => 'required|exists:project_material_dispatch_items,id',
            'items.*.quantity_damaged' => 'nullable|numeric|min:0',
        ]);

        try {
            $dispatch = $this->dispatches->confirmReceive($dispatch, $validated);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(new ProjectMaterialDispatchResource($dispatch), 'Receipt confirmed');
    }
}
