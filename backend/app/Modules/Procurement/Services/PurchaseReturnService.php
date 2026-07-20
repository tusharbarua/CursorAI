<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\PurchasePriceVarianceService;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\PurchaseReturn;
use App\Modules\Procurement\Models\PurchaseReturnLine;
use App\Modules\Procurement\Models\VendorBill;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseReturnService
{
    public function __construct(
        protected AccountingPostingService $posting,
        protected StockService $stock
    ) {}

    public function processPreInvoiceReturn(GoodsReceivedNote $grn, int $userId, array $data): PurchaseReturn
    {
        if ($grn->status !== 'posted') {
            throw new InvalidArgumentException('GRN must be posted before processing a pre-invoice return.');
        }

        return DB::transaction(function () use ($grn, $userId, $data) {
            $grn = $grn->load(['items', 'supplier']);
            $lines = $data['lines'] ?? [];
            if ($lines === []) {
                throw new InvalidArgumentException('Return lines are required.');
            }

            $returnDate = $data['return_date'] ?? now()->toDateString();
            $totals = ['subtotal' => 0.0, 'vat_amount' => 0.0];
            $preparedLines = [];

            foreach ($lines as $index => $line) {
                $grnItem = $grn->items->firstWhere('id', $line['grn_item_id'] ?? null);
                if (! $grnItem) {
                    throw new InvalidArgumentException('GRN item not found for return.');
                }

                $quantity = round((float) ($line['quantity'] ?? 0), 4);
                if ($quantity <= 0) {
                    throw new InvalidArgumentException('Return quantity must be greater than zero.');
                }

                $available = (float) $grnItem->quantity_received - (float) $grnItem->quantity_returned - (float) $grnItem->quantity_billed;
                if ($quantity > $available + 0.0001) {
                    throw new InvalidArgumentException('Return quantity exceeds unbilled received quantity.');
                }

                $subtotal = round($quantity * (float) $grnItem->unit_cost, 4);
                $totals['subtotal'] = round($totals['subtotal'] + $subtotal, 4);
                $preparedLines[] = [
                    'grn_item' => $grnItem,
                    'quantity' => $quantity,
                    'subtotal' => $subtotal,
                    'warehouse_id' => (int) ($line['warehouse_id'] ?? $grnItem->warehouse_id ?? $grn->warehouse_id),
                ];
            }

            $purchaseReturn = PurchaseReturn::create([
                'organization_id' => $grn->organization_id,
                'return_number' => $this->generateReturnNumber($grn->organization_id),
                'vendor_bill_id' => null,
                'goods_received_note_id' => $grn->id,
                'supplier_id' => $grn->supplier_id,
                'return_date' => $returnDate,
                'subtotal' => $totals['subtotal'],
                'vat_amount' => 0,
                'total_amount' => $totals['subtotal'],
                'settlement' => PurchaseReturn::SETTLEMENT_SUPPLIER_CREDIT,
                'reason' => $data['reason'] ?? 'Pre-invoice return',
                'status' => 'posted',
                'created_by' => $userId,
            ]);

            $journal = $this->posting->postGrniReturn(
                $grn->organization_id,
                $userId,
                $purchaseReturn->id,
                $purchaseReturn->return_number,
                $returnDate,
                $totals['subtotal'],
                $grn->supplier_id
            );

            foreach ($preparedLines as $index => $prepared) {
                $grnItem = $prepared['grn_item'];
                $movement = $this->stock->stockOut($grn->organization_id, $userId, [
                    'warehouse_id' => $prepared['warehouse_id'],
                    'product_id' => $grnItem->product_id,
                    'quantity' => $prepared['quantity'],
                    'reference_type' => PurchaseReturn::class,
                    'reference_id' => $purchaseReturn->id,
                    'notes' => "Pre-invoice return {$purchaseReturn->return_number}",
                    'for_sale' => false,
                ]);

                $grnItem->update([
                    'quantity_returned' => round((float) $grnItem->quantity_returned + $prepared['quantity'], 4),
                ]);

                PurchaseReturnLine::create([
                    'organization_id' => $grn->organization_id,
                    'purchase_return_id' => $purchaseReturn->id,
                    'grn_item_id' => $grnItem->id,
                    'product_id' => $grnItem->product_id,
                    'warehouse_id' => $prepared['warehouse_id'],
                    'line_number' => $index + 1,
                    'quantity' => $prepared['quantity'],
                    'unit_cost' => (float) $grnItem->unit_cost,
                    'subtotal' => $prepared['subtotal'],
                    'vat_amount' => 0,
                    'line_total' => $prepared['subtotal'],
                    'stock_movement_id' => $movement->id,
                ]);
            }

            $purchaseReturn->update(['journal_entry_id' => $journal->id]);

            return $purchaseReturn->load(['lines', 'journalEntry', 'goodsReceivedNote']);
        });
    }

    public function processReturn(VendorBill $bill, int $userId, array $data): PurchaseReturn
    {
        if (! $bill->journal_entry_id) {
            throw new InvalidArgumentException('Vendor bill must be posted before processing a purchase return.');
        }

        if ($bill->status === 'cancelled') {
            throw new InvalidArgumentException('Cannot return against a voided vendor bill.');
        }

        return DB::transaction(function () use ($bill, $userId, $data) {
            $bill = $bill->load(['lines.grnItem', 'goodsReceivedNote', 'supplier']);
            $grn = $bill->goodsReceivedNote;

            if ($grn && $grn->status !== 'posted') {
                throw new InvalidArgumentException('Cannot return against a voided or draft goods receipt.');
            }

            $lines = $data['lines'] ?? [];
            if ($lines === []) {
                throw new InvalidArgumentException('Return lines are required.');
            }

            $settlement = $data['settlement'] ?? PurchaseReturn::SETTLEMENT_REDUCE_AP;
            $returnDate = $data['return_date'] ?? now()->toDateString();
            $this->assertSettlementValid($bill, $settlement);

            $totals = ['subtotal' => 0.0, 'vat_amount' => 0.0, 'inventory_at_cost' => 0.0];
            $preparedLines = [];

            foreach ($lines as $index => $line) {
                $prepared = $this->prepareLine($bill, $grn, $line, $index + 1);
                $totals['subtotal'] = round($totals['subtotal'] + $prepared['subtotal'], 4);
                $totals['vat_amount'] = round($totals['vat_amount'] + $prepared['vat_amount'], 4);
                $totals['inventory_at_cost'] = round($totals['inventory_at_cost'] + $prepared['inventory_at_cost'], 4);
                $preparedLines[] = $prepared;
            }

            $purchaseReturn = PurchaseReturn::create([
                'organization_id' => $bill->organization_id,
                'return_number' => $this->generateReturnNumber($bill->organization_id),
                'vendor_bill_id' => $bill->id,
                'goods_received_note_id' => $grn?->id,
                'supplier_id' => $bill->supplier_id,
                'return_date' => $returnDate,
                'subtotal' => $totals['subtotal'],
                'vat_amount' => $totals['vat_amount'],
                'total_amount' => round($totals['subtotal'] + $totals['vat_amount'], 4),
                'settlement' => $settlement,
                'reason' => $data['reason'] ?? null,
                'status' => 'posted',
                'created_by' => $userId,
            ]);

            $journal = $this->posting->postPurchaseReturn(
                $bill->organization_id,
                $userId,
                $purchaseReturn->id,
                $purchaseReturn->return_number,
                $returnDate,
                $totals['subtotal'],
                $totals['vat_amount'],
                $settlement,
                $bill->supplier_id,
                $bill->project_id,
                $totals['inventory_at_cost']
            );

            foreach ($preparedLines as $prepared) {
                $stockMovementId = null;
                if ($prepared['product_id'] && $prepared['quantity'] > 0) {
                    $movement = $this->stock->stockOut($bill->organization_id, $userId, [
                        'warehouse_id' => $prepared['warehouse_id'],
                        'product_id' => $prepared['product_id'],
                        'quantity' => $prepared['quantity'],
                        'reference_type' => PurchaseReturn::class,
                        'reference_id' => $purchaseReturn->id,
                        'notes' => "Purchase return {$purchaseReturn->return_number}",
                        'for_sale' => false,
                    ]);
                    $stockMovementId = $movement->id;

                    if ($prepared['grn_item_id']) {
                        $grnItem = GrnItem::query()->find($prepared['grn_item_id']);
                        $grnItem?->update([
                            'quantity_returned' => round((float) $grnItem->quantity_returned + $prepared['quantity'], 4),
                        ]);
                    }
                }

                PurchaseReturnLine::create(array_merge($prepared['line_data'], [
                    'purchase_return_id' => $purchaseReturn->id,
                    'stock_movement_id' => $stockMovementId,
                ]));
            }

            $purchaseReturn->update(['journal_entry_id' => $journal->id]);
            $this->applyBillBalance($bill, $purchaseReturn, $settlement);

            return $purchaseReturn->load(['lines', 'journalEntry', 'vendorBill', 'supplier']);
        });
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function prepareLine(VendorBill $bill, ?GoodsReceivedNote $grn, array $line, int $lineNumber): array
    {
        $billLine = $bill->lines->firstWhere('id', $line['vendor_bill_line_id'] ?? null)
            ?? $bill->lines->firstWhere('product_id', $line['product_id'] ?? null);

        if (! $billLine) {
            throw new InvalidArgumentException('Vendor bill line not found for return.');
        }

        $quantity = round((float) ($line['quantity'] ?? 0), 4);
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Return quantity must be greater than zero.');
        }

        $grnItem = $billLine->grnItem;
        if ($grnItem) {
            $received = (float) $grnItem->quantity_received;
            $returned = (float) $grnItem->quantity_returned;
            if ($quantity + $returned > $received + 0.0001) {
                throw new InvalidArgumentException(
                    "Return quantity exceeds received quantity for GRN item {$grnItem->id}."
                );
            }
            $unitCost = (float) $grnItem->unit_cost;
            $warehouseId = (int) ($line['warehouse_id'] ?? $grnItem->warehouse_id ?? $grn?->warehouse_id);
        } else {
            if (! $billLine->product_id) {
                throw new InvalidArgumentException('Expense lines cannot be returned as inventory.');
            }
            $unitCost = (float) $billLine->unit_price;
            $warehouseId = (int) ($line['warehouse_id'] ?? 0);
            if (! $warehouseId) {
                throw new InvalidArgumentException('Warehouse is required for purchase returns.');
            }
        }

        $ratio = min(1, $quantity / max((float) $billLine->quantity, 0.0001));
        $lineSubtotal = round(((float) $billLine->line_total - (float) $billLine->vat_amount) * $ratio, 4);
        if ($lineSubtotal <= 0) {
            $lineSubtotal = round($quantity * (float) $billLine->unit_price, 4);
        }
        $lineVat = round((float) $billLine->vat_amount * $ratio, 4);
        $inventoryAtCost = round($quantity * $unitCost, 4);

        $existingReturnQty = (float) PurchaseReturnLine::query()
            ->where('organization_id', $bill->organization_id)
            ->whereHas('purchaseReturn', fn ($q) => $q->where('vendor_bill_id', $bill->id)->where('status', 'posted'))
            ->where('grn_item_id', $grnItem?->id)
            ->sum('quantity');

        if ($grnItem && $quantity + $existingReturnQty > (float) $grnItem->quantity_received + 0.0001) {
            throw new InvalidArgumentException('Total returned quantity exceeds received quantity.');
        }

        return [
            'product_id' => $billLine->product_id,
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
            'subtotal' => $lineSubtotal,
            'vat_amount' => $lineVat,
            'inventory_at_cost' => $inventoryAtCost,
            'grn_item_id' => $grnItem?->id,
            'line_data' => [
                'organization_id' => $bill->organization_id,
                'grn_item_id' => $grnItem?->id,
                'product_id' => $billLine->product_id,
                'warehouse_id' => $warehouseId,
                'line_number' => $lineNumber,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'subtotal' => $lineSubtotal,
                'vat_amount' => $lineVat,
                'line_total' => round($lineSubtotal + $lineVat, 4),
            ],
        ];
    }

    protected function assertSettlementValid(VendorBill $bill, string $settlement): void
    {
        if ($settlement === PurchaseReturn::SETTLEMENT_REDUCE_AP && (float) $bill->balance_amount <= 0) {
            throw new InvalidArgumentException(
                'Bill has no open balance. Use supplier_credit settlement after full payment.'
            );
        }
    }

    protected function applyBillBalance(VendorBill $bill, PurchaseReturn $purchaseReturn, string $settlement): void
    {
        $newBalance = max(0, round((float) $bill->balance_amount - (float) $purchaseReturn->total_amount, 4));
        $bill->update(['balance_amount' => $newBalance]);
    }

    protected function generateReturnNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "PR-{$year}-";
        $last = PurchaseReturn::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('return_number', 'like', "{$prefix}%")
            ->orderByDesc('return_number')
            ->value('return_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
