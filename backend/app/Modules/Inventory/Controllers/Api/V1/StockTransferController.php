<?php

namespace App\Modules\Inventory\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\StockTransferResource;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StockTransferController extends ApiController
{
    public function __construct(
        protected StockService $stock
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = StockTransfer::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['fromWarehouse', 'toWarehouse', 'lines.product']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $paginator = $query->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 25));

        return $this->paginated(
            $paginator->through(fn ($t) => new StockTransferResource($t))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_warehouse_id' => ['required', 'exists:warehouses,id'],
            'to_warehouse_id' => ['required', 'exists:warehouses,id', 'different:from_warehouse_id'],
            'transfer_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'exists:products,id'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.0001'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $transfer = $this->stock->createTransfer(
                $request->user()->organization_id,
                $request->user()->id,
                $validated
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->created(new StockTransferResource($transfer));
    }

    public function show(StockTransfer $stockTransfer): JsonResponse
    {
        return $this->success(new StockTransferResource(
            $stockTransfer->load(['fromWarehouse', 'toWarehouse', 'lines.product', 'creator', 'approver'])
        ));
    }

    public function update(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        if ($stockTransfer->status !== 'draft') {
            return $this->error('Only draft transfers can be updated.', 422);
        }

        $validated = $request->validate([
            'from_warehouse_id' => ['sometimes', 'exists:warehouses,id'],
            'to_warehouse_id' => ['sometimes', 'exists:warehouses,id'],
            'transfer_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.product_id' => ['required_with:lines', 'exists:products,id'],
            'lines.*.quantity' => ['required_with:lines', 'numeric', 'min:0.0001'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:50'],
        ]);

        $stockTransfer->update(collect($validated)->only([
            'from_warehouse_id', 'to_warehouse_id', 'transfer_date', 'notes',
        ])->filter()->all());

        if (isset($validated['lines'])) {
            $stockTransfer->lines()->delete();
            foreach ($validated['lines'] as $line) {
                $stockTransfer->lines()->create(array_merge($line, [
                    'organization_id' => $stockTransfer->organization_id,
                ]));
            }
        }

        return $this->success(new StockTransferResource(
            $stockTransfer->fresh(['fromWarehouse', 'toWarehouse', 'lines.product'])
        ));
    }

    public function destroy(StockTransfer $stockTransfer): JsonResponse
    {
        if (! in_array($stockTransfer->status, ['draft', 'cancelled'], true)) {
            return $this->error('Only draft transfers can be deleted.', 422);
        }

        $stockTransfer->delete();

        return $this->success(null, 'Transfer deleted');
    }

    public function approve(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        try {
            $transfer = $this->stock->approveTransfer($stockTransfer, $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new StockTransferResource($transfer));
    }

    public function complete(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        try {
            $transfer = $this->stock->completeTransfer($stockTransfer, $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new StockTransferResource(
            $transfer->load(['fromWarehouse', 'toWarehouse', 'lines.product'])
        ));
    }
}
