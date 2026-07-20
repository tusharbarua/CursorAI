<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Core\Models\User;
use App\Support\DocumentSequenceService;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GrnService
{
    public function __construct(
        protected StockService $stock,
        protected PurchaseOrderService $purchaseOrders,
        protected DocumentSequenceService $sequences,
        protected AccountingPostingService $posting
    ) {}

    public function generateNumber(int $organizationId, ?User $generatedBy = null): string
    {
        return $this->sequences->next(
            $organizationId,
            DocumentSequenceService::TYPE_GRN,
            null,
            $generatedBy
        );
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = GoodsReceivedNote::query()
            ->where('organization_id', $organizationId)
            ->with(['purchaseOrder', 'supplier', 'warehouse']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('grn_number', 'ilike', "%{$search}%")
                    ->orWhereHas('purchaseOrder', fn ($p) => $p->where('po_number', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($poId = $filters['purchase_order_id'] ?? null) {
            $query->where('purchase_order_id', $poId);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): GoodsReceivedNote
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $items = $data['items'] ?? [];
            unset($data['items']);

            $data['organization_id'] = $organizationId;
            $data['received_by'] = $userId;
            $data['grn_number'] = $data['grn_number'] ?? $this->generateNumber($organizationId);
            $data['status'] = 'draft';

            $grn = GoodsReceivedNote::create($data);
            $this->syncItems($grn, $items);

            return $this->loadFull($grn);
        });
    }

    public function createFromPo(PurchaseOrder $po, int $userId, array $overrides = []): GoodsReceivedNote
    {
        if (! $po->isReceivable()) {
            throw new InvalidArgumentException('Purchase order is not in a receivable status.');
        }

        return DB::transaction(function () use ($po, $userId, $overrides) {
            $po->load('lines');

            $items = [];
            foreach ($po->lines as $line) {
                $remaining = $line->remainingQuantity();
                if ($remaining <= 0) {
                    continue;
                }

                $items[] = [
                    'purchase_order_line_id' => $line->id,
                    'product_id' => $line->product_id,
                    'description' => $line->description,
                    'quantity_received' => $remaining,
                    'quantity_damaged' => 0,
                    'unit' => $line->unit,
                    'unit_cost' => $line->unit_price,
                    'vat_amount' => $line->vat_amount,
                    'warehouse_id' => $line->warehouse_id ?? $po->warehouse_id,
                    'line_number' => $line->line_number,
                ];
            }

            if (empty($items) && empty($overrides['items'])) {
                throw new InvalidArgumentException('No remaining quantities to receive on this purchase order.');
            }

            return $this->create($po->organization_id, $userId, array_merge([
                'purchase_order_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'project_id' => $po->project_id,
                'warehouse_id' => $po->warehouse_id,
                'received_date' => now()->toDateString(),
                'items' => $items,
            ], $overrides));
        });
    }

    public function postGrn(GoodsReceivedNote $grn, int $userId): GoodsReceivedNote
    {
        if ($grn->status !== 'draft') {
            throw new InvalidArgumentException('Only draft GRNs can be posted.');
        }

        return DB::transaction(function () use ($grn, $userId) {
            $grn = $this->loadFull($grn);
            $po = $grn->purchaseOrder;

            if (! $po) {
                throw new InvalidArgumentException('GRN must be linked to a purchase order.');
            }

            $inventoryAmount = 0.0;

            foreach ($grn->items as $item) {
                $goodQty = (float) $item->quantity_received;
                $damagedQty = (float) $item->quantity_damaged;

                if ($goodQty <= 0 && $damagedQty <= 0) {
                    continue;
                }

                if ($goodQty > 0 && $item->product_id) {
                    $inventoryAmount = round($inventoryAmount + ($goodQty * (float) $item->unit_cost), 4);

                    $this->stock->stockIn($grn->organization_id, $userId, [
                        'warehouse_id' => $item->warehouse_id ?? $grn->warehouse_id,
                        'product_id' => $item->product_id,
                        'quantity' => $goodQty,
                        'unit_cost' => (float) $item->unit_cost,
                        'reference_type' => GoodsReceivedNote::class,
                        'reference_id' => $grn->id,
                        'project_id' => $grn->project_id,
                        'supplier_id' => $grn->supplier_id,
                        'batch_number' => $item->batch_number,
                        'serial_number' => $item->serial_number,
                        'notes' => "GRN {$grn->grn_number} receipt",
                        'post_accounting' => false,
                    ]);
                }

                if ($damagedQty > 0 && $item->product_id) {
                    $this->stock->stockIn($grn->organization_id, $userId, [
                        'warehouse_id' => $item->warehouse_id ?? $grn->warehouse_id,
                        'product_id' => $item->product_id,
                        'quantity' => $damagedQty,
                        'unit_cost' => (float) $item->unit_cost,
                        'reference_type' => GoodsReceivedNote::class,
                        'reference_id' => $grn->id,
                        'project_id' => $grn->project_id,
                        'supplier_id' => $grn->supplier_id,
                        'batch_number' => $item->batch_number,
                        'notes' => "GRN {$grn->grn_number} damaged receipt",
                        'post_accounting' => false,
                    ]);

                    $this->stock->damaged($grn->organization_id, $userId, [
                        'warehouse_id' => $item->warehouse_id ?? $grn->warehouse_id,
                        'product_id' => $item->product_id,
                        'quantity' => $damagedQty,
                        'reference_type' => GoodsReceivedNote::class,
                        'reference_id' => $grn->id,
                        'notes' => "GRN {$grn->grn_number} damaged write-off",
                    ]);
                }

                if ($item->purchase_order_line_id) {
                    $poLine = PurchaseOrderLine::find($item->purchase_order_line_id);
                    if ($poLine) {
                        $poLine->update([
                            'received_quantity' => round((float) $poLine->received_quantity + $goodQty + $damagedQty, 4),
                        ]);
                    }
                }
            }

            $updates = ['status' => 'posted'];
            if ($inventoryAmount > 0) {
                $journal = $this->posting->postGoodsReceipt(
                    $grn->organization_id,
                    $userId,
                    $grn->id,
                    $grn->grn_number,
                    $grn->received_date->format('Y-m-d'),
                    $inventoryAmount,
                    $grn->supplier_id,
                    $grn->project_id
                );
                $updates['journal_entry_id'] = $journal->id;
            }

            $grn->update($updates);
            $this->purchaseOrders->refreshReceiveStatus($po->fresh());

            return $this->loadFull($grn->fresh());
        });
    }

    public function loadFull(GoodsReceivedNote $grn): GoodsReceivedNote
    {
        return $grn->load([
            'purchaseOrder.supplier', 'supplier', 'project', 'warehouse',
            'items.product', 'items.purchaseOrderLine', 'items.warehouse',
            'vendorBill', 'receiver', 'journalEntry',
        ]);
    }

    protected function syncItems(GoodsReceivedNote $grn, array $items): void
    {
        $grn->items()->delete();

        foreach ($items as $index => $item) {
            GrnItem::create([
                'organization_id' => $grn->organization_id,
                'goods_received_note_id' => $grn->id,
                'purchase_order_line_id' => $item['purchase_order_line_id'] ?? null,
                'product_id' => $item['product_id'] ?? null,
                'line_number' => $item['line_number'] ?? ($index + 1),
                'description' => $item['description'],
                'quantity_received' => $item['quantity_received'] ?? 0,
                'quantity_damaged' => $item['quantity_damaged'] ?? 0,
                'unit' => $item['unit'] ?? 'pcs',
                'unit_cost' => $item['unit_cost'] ?? 0,
                'vat_amount' => $item['vat_amount'] ?? 0,
                'batch_number' => $item['batch_number'] ?? null,
                'serial_number' => $item['serial_number'] ?? null,
                'warehouse_id' => $item['warehouse_id'] ?? $grn->warehouse_id,
                'inspection_notes' => $item['inspection_notes'] ?? null,
            ]);
        }
    }
}
