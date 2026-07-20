<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillLine;
use InvalidArgumentException;

class PurchasePriceVarianceService
{
    public function __construct(
        protected AccountMappingService $mappings
    ) {}

    /**
     * @return array{requires_ppv: bool, inventory_at_grn_cost: float|null, bill_subtotal: float, variance: float}
     */
    public function resolveForBill(VendorBill $bill): array
    {
        $bill = $bill->load(['lines.grnItem', 'goodsReceivedNote.items']);
        $productLines = $bill->lines->filter(fn (VendorBillLine $line) => ! empty($line->product_id));

        if ($productLines->isEmpty()) {
            return [
                'requires_ppv' => false,
                'inventory_at_grn_cost' => null,
                'bill_subtotal' => (float) $bill->subtotal,
                'variance' => 0.0,
            ];
        }

        $grn = $bill->goodsReceivedNote;
        if (! $grn || $grn->status !== 'posted') {
            return [
                'requires_ppv' => false,
                'inventory_at_grn_cost' => null,
                'bill_subtotal' => (float) $bill->subtotal,
                'variance' => 0.0,
            ];
        }

        $billInventorySubtotal = round($productLines->sum(fn (VendorBillLine $l) => (float) $l->line_total - (float) $l->vat_amount), 4);
        if ($billInventorySubtotal <= 0) {
            $billInventorySubtotal = round($productLines->sum(fn (VendorBillLine $l) => (float) $l->quantity * (float) $l->unit_price), 4);
        }

        $grnValue = 0.0;
        foreach ($productLines as $line) {
            $grnItem = $line->grnItem;
            if (! $grnItem) {
                throw new InvalidArgumentException(
                    'Product bill lines linked to a GRN must reference GRN items for purchase price variance.'
                );
            }

            $qty = (float) $line->quantity;
            $receivedQty = (float) $grnItem->quantity_received;
            $available = $receivedQty - (float) $grnItem->quantity_returned - (float) $grnItem->quantity_billed;
            if ($qty > $available + 0.0001) {
                throw new InvalidArgumentException(
                    "Bill quantity ({$qty}) exceeds unbilled GRN quantity ({$available}) for product line {$line->id}."
                );
            }

            $grnValue = round($grnValue + ($qty * (float) $grnItem->unit_cost), 4);
        }

        $variance = round($billInventorySubtotal - $grnValue, 4);
        $requiresPpv = abs($variance) >= 0.0001;

        if ($requiresPpv) {
            $this->mappings->require($bill->organization_id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        }

        return [
            'requires_ppv' => $requiresPpv,
            'inventory_at_grn_cost' => $grnValue,
            'bill_subtotal' => $billInventorySubtotal,
            'variance' => $variance,
        ];
    }

    public function markLinesBilled(VendorBill $bill): void
    {
        foreach ($bill->lines as $line) {
            if (! $line->grn_item_id) {
                continue;
            }

            $grnItem = GrnItem::query()->find($line->grn_item_id);
            if ($grnItem) {
                $grnItem->update([
                    'quantity_billed' => round((float) $grnItem->quantity_billed + (float) $line->quantity, 4),
                ]);
            }
        }
    }
}
