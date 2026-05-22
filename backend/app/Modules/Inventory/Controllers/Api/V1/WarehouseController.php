<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\WarehouseResource;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends ApiController
{
    public function __construct(
        protected WarehouseService $warehouses
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->warehouses->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'is_active', 'type']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($w) => new WarehouseResource($w))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'in:main,site,transit,damaged'],
            'address' => ['nullable', 'string'],
            'district' => ['nullable', 'string', 'max:100'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $warehouse = $this->warehouses->create(
            $request->user()->organization_id,
            $validated
        );

        return $this->created(new WarehouseResource($warehouse->load('manager')));
    }

    public function show(Warehouse $warehouse): JsonResponse
    {
        return $this->success(new WarehouseResource($warehouse->load('manager')));
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:20'],
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['nullable', 'in:main,site,transit,damaged'],
            'address' => ['nullable', 'string'],
            'district' => ['nullable', 'string', 'max:100'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $warehouse = $this->warehouses->update($warehouse, $validated);

        return $this->success(new WarehouseResource($warehouse));
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        $warehouse->delete();

        return $this->success(null, 'Warehouse deleted');
    }
}
