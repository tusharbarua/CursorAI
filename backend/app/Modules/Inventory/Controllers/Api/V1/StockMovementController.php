<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\StockMovementResource;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StockMovementController extends ApiController
{
    public function __construct(
        protected StockService $stock
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->stock->paginateMovements(
            $request->user()->organization_id,
            $request->only(['warehouse_id', 'product_id', 'movement_type', 'from', 'to']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($m) => new StockMovementResource($m))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:stock_in,stock_out,adjust,opening,damage'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'not_in:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:50'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'project_id' => ['nullable', 'integer'],
            'reference_type' => ['nullable', 'string'],
            'reference_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string'],
            'post_accounting' => ['prohibited'],
            'vat_amount' => ['nullable', 'numeric', 'min:0'],
            'for_sale' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('post_accounting')) {
            return $this->error(
                'Direct stock-in accounting is not supported. Use Goods Receipt (GRNI) then supplier bill.',
                422
            );
        }

        $orgId = $request->user()->organization_id;
        $userId = $request->user()->id;

        try {
            $movement = match ($validated['action']) {
                'stock_in' => $this->stock->stockIn($orgId, $userId, $validated),
                'stock_out' => $this->stock->stockOut($orgId, $userId, $validated),
                'adjust' => $this->stock->adjust($orgId, $userId, $validated),
                'opening' => $this->stock->openingBalance($orgId, $userId, $validated),
                'damage' => $this->stock->damaged($orgId, $userId, $validated),
            };
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->created(new StockMovementResource($movement));
    }
}
