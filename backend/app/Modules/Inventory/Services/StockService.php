<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductBatch;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferLine;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    public function __construct(
        protected AccountingPostingService $posting
    ) {}

    public function stockIn(int $organizationId, int $userId, array $data): StockMovement
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $quantity = (float) $data['quantity'];
            $unitCost = (float) ($data['unit_cost'] ?? 0);
            $totalCost = round($quantity * $unitCost, 4);
            $batchNumber = $data['batch_number'] ?? ('BATCH-' . now()->format('YmdHis'));

            $movement = $this->createMovement($organizationId, $userId, [
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'movement_type' => 'receipt',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'reference_type' => $data['reference_type'] ?? 'stock_receipt',
                'reference_id' => $data['reference_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'batch_number' => $batchNumber,
                'serial_number' => $data['serial_number'] ?? null,
            ]);

            $this->upsertBatch($organizationId, $data['warehouse_id'], $data['product_id'], $batchNumber, $quantity, $unitCost, $data['supplier_id'] ?? null);
            $this->adjustStockLevel($organizationId, $data['warehouse_id'], $data['product_id'], $quantity, $unitCost);

            if (! empty($data['post_accounting'])) {
                $vatAmount = (float) ($data['vat_amount'] ?? 0);
                $subtotal = $totalCost;
                $entry = $this->posting->postVendorBill(
                    $organizationId,
                    $userId,
                    $movement->id,
                    $movement->movement_number,
                    now()->toDateString(),
                    $subtotal,
                    $vatAmount,
                    true
                );
                $movement->update(['journal_entry_id' => $entry->id]);
            }

            return $movement->fresh(['warehouse', 'product', 'journalEntry']);
        });
    }

    /**
     * Restore returned goods at explicit historical unit cost (not current product cost).
     */
    public function stockReturn(int $organizationId, int $userId, array $data): StockMovement
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $quantity = (float) $data['quantity'];
            $unitCost = (float) ($data['unit_cost'] ?? 0);
            if ($quantity <= 0) {
                throw new InvalidArgumentException('Return quantity must be greater than zero.');
            }
            if ($unitCost < 0) {
                throw new InvalidArgumentException('Historical unit cost cannot be negative.');
            }

            $totalCost = round($quantity * $unitCost, 4);
            $batchNumber = $data['batch_number'] ?? ('RET-'.now()->format('YmdHis'));

            $movement = $this->createMovement($organizationId, $userId, [
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'movement_type' => 'return',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'reference_type' => $data['reference_type'] ?? 'sales_return',
                'reference_id' => $data['reference_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'notes' => $data['notes'] ?? 'Sales return receipt',
                'batch_number' => $batchNumber,
                'serial_number' => $data['serial_number'] ?? null,
            ]);

            $this->upsertBatch($organizationId, $data['warehouse_id'], $data['product_id'], $batchNumber, $quantity, $unitCost, null);
            $this->adjustStockLevel($organizationId, $data['warehouse_id'], $data['product_id'], $quantity, $unitCost);

            return $movement->fresh(['warehouse', 'product']);
        });
    }

    public function stockOut(int $organizationId, int $userId, array $data): StockMovement
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $quantity = (float) $data['quantity'];
            $fifoCost = $this->consumeFifo($organizationId, $data['warehouse_id'], $data['product_id'], $quantity);
            $unitCost = $quantity > 0 ? round($fifoCost / $quantity, 4) : 0;
            $totalCost = $fifoCost;

            $this->ensureAvailable($organizationId, $data['warehouse_id'], $data['product_id'], $quantity);

            $movement = $this->createMovement($organizationId, $userId, [
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'movement_type' => 'issue',
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'reference_type' => $data['reference_type'] ?? 'stock_issue',
                'reference_id' => $data['reference_id'] ?? null,
                'project_id' => $data['project_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->adjustStockLevel($organizationId, $data['warehouse_id'], $data['product_id'], -$quantity);

            if (! empty($data['for_sale'])) {
                $entry = $this->postCogs($organizationId, $userId, $totalCost, StockMovement::class, $movement->id);
                $movement->update(['journal_entry_id' => $entry->id]);
            }

            return $movement->fresh(['warehouse', 'product', 'journalEntry']);
        });
    }

    public function adjust(int $organizationId, int $userId, array $data): StockMovement
    {
        $quantity = (float) $data['quantity'];
        if ($quantity == 0) {
            throw new InvalidArgumentException('Adjustment quantity cannot be zero.');
        }

        if ($quantity > 0) {
            return $this->stockIn($organizationId, $userId, array_merge($data, [
                'movement_type' => 'adjustment',
                'reference_type' => 'adjustment',
                'post_accounting' => false,
            ]));
        }

        return $this->stockOut($organizationId, $userId, array_merge($data, [
            'quantity' => abs($quantity),
            'reference_type' => 'adjustment',
            'for_sale' => false,
        ]));
    }

    public function openingBalance(int $organizationId, int $userId, array $data): StockMovement
    {
        return $this->stockIn($organizationId, $userId, array_merge($data, [
            'reference_type' => 'opening_balance',
            'post_accounting' => false,
            'notes' => $data['notes'] ?? 'Opening balance',
        ]));
    }

    public function damaged(int $organizationId, int $userId, array $data): StockMovement
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $movement = $this->stockOut($organizationId, $userId, array_merge($data, [
                'reference_type' => 'damage',
                'for_sale' => false,
                'notes' => $data['notes'] ?? 'Damaged stock write-off',
            ]));

            $movement->update(['movement_type' => 'adjustment']);

            return $movement->fresh(['warehouse', 'product']);
        });
    }

    public function reserve(int $organizationId, int $userId, array $data): StockReservation
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $quantity = (float) $data['quantity'];
            $this->ensureAvailable($organizationId, $data['warehouse_id'], $data['product_id'], $quantity);

            $reservation = StockReservation::create([
                'organization_id' => $organizationId,
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'quantity' => $quantity,
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'status' => 'active',
                'expires_at' => $data['expires_at'] ?? null,
                'created_by' => $userId,
            ]);

            $level = $this->getOrCreateStockLevel($organizationId, $data['warehouse_id'], $data['product_id']);
            $level->quantity_reserved = (float) $level->quantity_reserved + $quantity;
            $level->quantity_available = (float) $level->quantity_on_hand - (float) $level->quantity_reserved;
            $level->save();

            return $reservation->fresh(['warehouse', 'product']);
        });
    }

    public function release(StockReservation $reservation): StockReservation
    {
        if ($reservation->status !== 'active') {
            throw new InvalidArgumentException('Only active reservations can be released.');
        }

        return DB::transaction(function () use ($reservation) {
            $level = $this->getOrCreateStockLevel(
                $reservation->organization_id,
                $reservation->warehouse_id,
                $reservation->product_id
            );

            $quantity = (float) $reservation->quantity;
            $level->quantity_reserved = max(0, (float) $level->quantity_reserved - $quantity);
            $level->quantity_available = (float) $level->quantity_on_hand - (float) $level->quantity_reserved;
            $level->save();

            $reservation->update(['status' => 'cancelled']);

            return $reservation->fresh();
        });
    }

    public function createTransfer(int $organizationId, int $userId, array $data): StockTransfer
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            if ($data['from_warehouse_id'] === $data['to_warehouse_id']) {
                throw new InvalidArgumentException('Source and destination warehouses must differ.');
            }

            $transfer = StockTransfer::create([
                'organization_id' => $organizationId,
                'transfer_number' => $this->nextTransferNumber($organizationId),
                'from_warehouse_id' => $data['from_warehouse_id'],
                'to_warehouse_id' => $data['to_warehouse_id'],
                'transfer_date' => $data['transfer_date'] ?? now()->toDateString(),
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            foreach ($data['lines'] as $line) {
                StockTransferLine::create([
                    'organization_id' => $organizationId,
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'] ?? 0,
                    'batch_number' => $line['batch_number'] ?? null,
                ]);
            }

            return $transfer->fresh(['lines.product', 'fromWarehouse', 'toWarehouse']);
        });
    }

    public function approveTransfer(StockTransfer $transfer, int $userId): StockTransfer
    {
        if ($transfer->status !== 'draft') {
            throw new InvalidArgumentException('Only draft transfers can be approved.');
        }

        $transfer->load('lines');

        foreach ($transfer->lines as $line) {
            $this->ensureAvailable(
                $transfer->organization_id,
                $transfer->from_warehouse_id,
                $line->product_id,
                (float) $line->quantity
            );
        }

        $transfer->update([
            'status' => 'in_transit',
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);

        return $transfer->fresh(['lines.product', 'approver']);
    }

    public function completeTransfer(StockTransfer $transfer, int $userId): StockTransfer
    {
        if ($transfer->status !== 'in_transit') {
            throw new InvalidArgumentException('Only in-transit transfers can be completed.');
        }

        return DB::transaction(function () use ($transfer, $userId) {
            $transfer->load('lines');

            foreach ($transfer->lines as $line) {
                $quantity = (float) $line->quantity;
                $fifoCost = $this->consumeFifo(
                    $transfer->organization_id,
                    $transfer->from_warehouse_id,
                    $line->product_id,
                    $quantity
                );
                $unitCost = $quantity > 0 ? round($fifoCost / $quantity, 4) : 0;

                $this->createMovement($transfer->organization_id, $userId, [
                    'warehouse_id' => $transfer->from_warehouse_id,
                    'product_id' => $line->product_id,
                    'movement_type' => 'transfer_out',
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'total_cost' => $fifoCost,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'batch_number' => $line->batch_number,
                ]);

                $this->adjustStockLevel(
                    $transfer->organization_id,
                    $transfer->from_warehouse_id,
                    $line->product_id,
                    -$quantity
                );

                $batchNumber = $line->batch_number ?? ('TRF-' . $transfer->transfer_number);
                $this->upsertBatch(
                    $transfer->organization_id,
                    $transfer->to_warehouse_id,
                    $line->product_id,
                    $batchNumber,
                    $quantity,
                    $unitCost
                );

                $this->createMovement($transfer->organization_id, $userId, [
                    'warehouse_id' => $transfer->to_warehouse_id,
                    'product_id' => $line->product_id,
                    'movement_type' => 'transfer_in',
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'total_cost' => $fifoCost,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'batch_number' => $batchNumber,
                ]);

                $this->adjustStockLevel(
                    $transfer->organization_id,
                    $transfer->to_warehouse_id,
                    $line->product_id,
                    $quantity,
                    $unitCost
                );
            }

            $transfer->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            return $transfer->fresh(['lines.product', 'fromWarehouse', 'toWarehouse']);
        });
    }

    public function paginateMovements(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = StockMovement::query()
            ->where('organization_id', $organizationId)
            ->with(['warehouse', 'product', 'creator']);

        if ($warehouseId = $filters['warehouse_id'] ?? null) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($productId = $filters['product_id'] ?? null) {
            $query->where('product_id', $productId);
        }

        if ($type = $filters['movement_type'] ?? null) {
            $query->where('movement_type', $type);
        }

        if ($from = $filters['from'] ?? null) {
            $query->where('movement_at', '>=', $from);
        }

        if ($to = $filters['to'] ?? null) {
            $query->where('movement_at', '<=', $to);
        }

        return $query->orderByDesc('movement_at')->paginate($perPage);
    }

    public function lowStock(int $organizationId, ?int $warehouseId = null): array
    {
        $query = StockLevel::query()
            ->where('organization_id', $organizationId)
            ->with(['product', 'warehouse'])
            ->whereHas('product', fn ($q) => $q->where('is_active', true));

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query->get()
            ->filter(function (StockLevel $level) {
                $reorder = (float) ($level->product->reorder_level ?? 0);
                $minimum = (float) ($level->product->minimum_stock ?? 0);
                $threshold = max($reorder, $minimum);

                return $threshold > 0 && (float) $level->quantity_available <= $threshold;
            })
            ->map(fn (StockLevel $level) => [
                'warehouse_id' => $level->warehouse_id,
                'warehouse_name' => $level->warehouse->name,
                'product_id' => $level->product_id,
                'sku' => $level->product->sku,
                'product_name' => $level->product->name,
                'quantity_on_hand' => (float) $level->quantity_on_hand,
                'quantity_available' => (float) $level->quantity_available,
                'reorder_level' => (float) $level->product->reorder_level,
                'minimum_stock' => (float) $level->product->minimum_stock,
            ])
            ->values()
            ->all();
    }

    public function warehouseSummary(int $organizationId, ?int $warehouseId = null): array
    {
        $query = StockLevel::query()
            ->where('organization_id', $organizationId)
            ->with(['product', 'warehouse']);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        $levels = $query->get();

        $byWarehouse = $levels->groupBy('warehouse_id')->map(function ($items, $whId) {
            $warehouse = $items->first()->warehouse;
            $totalValue = $items->sum(fn ($l) => (float) $l->quantity_on_hand * (float) $l->average_cost);

            return [
                'warehouse_id' => $whId,
                'warehouse_code' => $warehouse->code,
                'warehouse_name' => $warehouse->name,
                'product_count' => $items->count(),
                'total_quantity' => round($items->sum(fn ($l) => (float) $l->quantity_on_hand), 4),
                'total_value' => round($totalValue, 4),
            ];
        })->values();

        return [
            'warehouses' => $byWarehouse->all(),
            'grand_total_value' => round($byWarehouse->sum('total_value'), 4),
        ];
    }

    protected function postCogs(
        int $organizationId,
        int $userId,
        float $amount,
        string $referenceType,
        int $referenceId
    ) {
        return $this->posting->postCogs(
            $organizationId,
            $userId,
            $referenceType,
            $referenceId,
            'COGS-'.$referenceId,
            now()->toDateString(),
            $amount
        );
    }

    protected function createMovement(int $organizationId, int $userId, array $data): StockMovement
    {
        return StockMovement::create([
            'organization_id' => $organizationId,
            'movement_number' => $this->nextMovementNumber($organizationId),
            'warehouse_id' => $data['warehouse_id'],
            'product_id' => $data['product_id'],
            'movement_type' => $data['movement_type'],
            'quantity' => $data['quantity'],
            'unit_cost' => $data['unit_cost'] ?? 0,
            'total_cost' => $data['total_cost'] ?? 0,
            'reference_type' => $data['reference_type'] ?? null,
            'reference_id' => $data['reference_id'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'batch_number' => $data['batch_number'] ?? null,
            'serial_number' => $data['serial_number'] ?? null,
            'created_by' => $userId,
            'movement_at' => $data['movement_at'] ?? now(),
        ]);
    }

    protected function getOrCreateStockLevel(int $organizationId, int $warehouseId, int $productId): StockLevel
    {
        return StockLevel::firstOrCreate(
            [
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
            ],
            [
                'organization_id' => $organizationId,
                'quantity_on_hand' => 0,
                'quantity_reserved' => 0,
                'quantity_available' => 0,
                'average_cost' => 0,
            ]
        );
    }

    protected function adjustStockLevel(
        int $organizationId,
        int $warehouseId,
        int $productId,
        float $quantityDelta,
        ?float $unitCost = null
    ): StockLevel {
        $level = $this->getOrCreateStockLevel($organizationId, $warehouseId, $productId);

        if ($quantityDelta > 0 && $unitCost !== null) {
            $oldQty = (float) $level->quantity_on_hand;
            $oldCost = (float) $level->average_cost;
            $newQty = $oldQty + $quantityDelta;
            $level->average_cost = $newQty > 0
                ? round((($oldQty * $oldCost) + ($quantityDelta * $unitCost)) / $newQty, 4)
                : $unitCost;
        }

        $level->quantity_on_hand = (float) $level->quantity_on_hand + $quantityDelta;
        $level->quantity_available = (float) $level->quantity_on_hand - (float) $level->quantity_reserved;
        $level->save();

        return $level;
    }

    protected function ensureAvailable(int $organizationId, int $warehouseId, int $productId, float $quantity): void
    {
        $level = $this->getOrCreateStockLevel($organizationId, $warehouseId, $productId);

        if ((float) $level->quantity_available < $quantity) {
            $product = Product::find($productId);
            throw new InvalidArgumentException(
                "Insufficient stock for {$product?->sku}. Available: {$level->quantity_available}, requested: {$quantity}"
            );
        }
    }

    protected function upsertBatch(
        int $organizationId,
        int $warehouseId,
        int $productId,
        string $batchNumber,
        float $quantity,
        float $unitCost,
        ?int $supplierId = null
    ): ProductBatch {
        $batch = ProductBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('batch_number', $batchNumber)
            ->first();

        if ($batch) {
            $batch->quantity_on_hand = (float) $batch->quantity_on_hand + $quantity;
            $batch->unit_cost = $unitCost;
            $batch->save();

            return $batch;
        }

        return ProductBatch::create([
            'organization_id' => $organizationId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'batch_number' => $batchNumber,
            'quantity_on_hand' => $quantity,
            'unit_cost' => $unitCost,
            'supplier_id' => $supplierId,
        ]);
    }

    protected function consumeFifo(int $organizationId, int $warehouseId, int $productId, float $quantity): float
    {
        $remaining = $quantity;
        $totalCost = 0.0;

        $batches = ProductBatch::query()
            ->where('organization_id', $organizationId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('quantity_on_hand', '>', 0)
            ->orderBy('created_at')
            ->lockForUpdate()
            ->get();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $available = (float) $batch->quantity_on_hand;
            $take = min($available, $remaining);
            $batch->quantity_on_hand = $available - $take;
            $batch->save();

            $totalCost += $take * (float) $batch->unit_cost;
            $remaining -= $take;
        }

        if ($remaining > 0) {
            $level = $this->getOrCreateStockLevel($organizationId, $warehouseId, $productId);
            $totalCost += $remaining * (float) $level->average_cost;
        }

        return round($totalCost, 4);
    }

    protected function nextMovementNumber(int $organizationId): string
    {
        $count = StockMovement::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'SM-' . now()->format('Y') . '-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }

    protected function nextTransferNumber(int $organizationId): string
    {
        $count = StockTransfer::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'ST-' . now()->format('Y') . '-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }
}
