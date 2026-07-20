<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillLine;
use App\Modules\Procurement\Support\VendorBillLineType;
use InvalidArgumentException;

/**
 * Validates bill lines and resolves GRNI / PPV / expense posting amounts.
 *
 * Policy:
 * - Inventory recognition happens on GRN (Dr Inventory / Cr GRNI).
 * - GRN-linked bill lines clear GRNI; never debit Inventory again.
 * - Inventory product lines without grn_item_id are rejected (require GRN first).
 * - Expense / service / fixed-asset lines debit operating expenses (or FA mapping later).
 * - Header goods_received_note_id alone is never enough for GRNI clearing.
 */
class VendorBillLineAllocationService
{
    public function __construct(
        protected AccountMappingService $mappings
    ) {}

    /**
     * @return array{
     *   lines: list<array<string, mixed>>,
     *   grni_clear_amount: float|null,
     *   grn_linked_subtotal: float,
     *   expense_amount: float,
     *   bill_inventory_subtotal: float,
     *   variance: float,
     *   requires_ppv: bool,
     *   taxable_amount: float,
     *   has_grn_linked: bool,
     *   has_expense: bool
     * }
     */
    public function resolveForBill(VendorBill $bill): array
    {
        $bill = $bill->load([
            'lines.grnItem.goodsReceivedNote',
            'goodsReceivedNote',
        ]);

        if ($bill->lines->isEmpty()) {
            throw new InvalidArgumentException('Vendor bill has no lines to post.');
        }

        $classified = [];
        $grniClear = 0.0;
        $grnLinkedSubtotal = 0.0;
        $expenseAmount = 0.0;
        $seenGrnItemQty = [];

        foreach ($bill->lines as $line) {
            $row = $this->classifyAndValidateLine($bill, $line, $seenGrnItemQty);
            $classified[] = $row;
            $net = $row['line_net'];

            if ($row['line_type'] === VendorBillLineType::GRN_INVENTORY) {
                $grniClear = round($grniClear + $row['grni_clear_amount'], 4);
                $grnLinkedSubtotal = round($grnLinkedSubtotal + $net, 4);
                $grnItemId = (int) $row['grn_item_id'];
                $seenGrnItemQty[$grnItemId] = round(($seenGrnItemQty[$grnItemId] ?? 0) + (float) $row['billed_quantity'], 4);
            } else {
                $expenseAmount = round($expenseAmount + $net, 4);
            }
        }

        $hasGrn = $grniClear > 0.00005;
        $hasExpense = $expenseAmount > 0.00005;

        if ($bill->goods_received_note_id && ! $hasGrn) {
            throw new InvalidArgumentException(
                'Vendor bill references a GRN header but has no GRN-item allocations. Each inventory line must set grn_item_id.'
            );
        }

        $variance = 0.0;
        $requiresPpv = false;
        if ($hasGrn) {
            $this->mappings->require($bill->organization_id, AccountMapping::KEY_GOODS_RECEIVED_NOT_INVOICED);
            $variance = round($grnLinkedSubtotal - $grniClear, 4);
            $requiresPpv = abs($variance) >= 0.0001;
            if ($requiresPpv) {
                $this->mappings->require($bill->organization_id, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
            }
        }

        if ($hasExpense) {
            $this->mappings->require($bill->organization_id, AccountMapping::KEY_OPERATING_EXPENSES);
        }

        return [
            'lines' => $classified,
            'grni_clear_amount' => $hasGrn ? $grniClear : null,
            'grn_linked_subtotal' => $grnLinkedSubtotal,
            'expense_amount' => $expenseAmount,
            'bill_inventory_subtotal' => $grnLinkedSubtotal,
            'variance' => $variance,
            'requires_ppv' => $requiresPpv,
            'taxable_amount' => round($grnLinkedSubtotal + $expenseAmount, 4),
            'has_grn_linked' => $hasGrn,
            'has_expense' => $hasExpense,
            // Backward-compatible aliases used by older callers/tests
            'bill_subtotal' => round($grnLinkedSubtotal + $expenseAmount, 4),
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

    /**
     * @param  array<int, float>  $seenGrnItemQty
     * @return array<string, mixed>
     */
    protected function classifyAndValidateLine(VendorBill $bill, VendorBillLine $line, array $seenGrnItemQty): array
    {
        $explicit = $line->line_type ?: null;
        $lineNet = round((float) $line->line_total - (float) $line->vat_amount, 4);
        if ($lineNet <= 0) {
            $lineNet = round((float) $line->quantity * (float) $line->unit_price, 4);
        }

        if ($line->grn_item_id) {
            return $this->validateGrnLinkedLine($bill, $line, $lineNet, $seenGrnItemQty, $explicit);
        }

        if ($explicit === VendorBillLineType::GRN_INVENTORY) {
            throw new InvalidArgumentException(
                "Bill line {$line->line_number} is typed as grn_inventory but grn_item_id is missing."
            );
        }

        if (! empty($line->product_id) && ! in_array($explicit, [
            VendorBillLineType::DIRECT_EXPENSE,
            VendorBillLineType::FIXED_ASSET,
            VendorBillLineType::SERVICE,
        ], true)) {
            throw new InvalidArgumentException(
                "Inventory product on bill line {$line->line_number} requires a GRN item link (grn_item_id). ".
                'Direct Inventory debit from supplier bills is not permitted under perpetual GRNI policy. '.
                'Receive goods via GRN first, or mark the line as direct_expense / service / fixed_asset.'
            );
        }

        $type = $explicit ?: (
            empty($line->product_id)
                ? VendorBillLineType::DIRECT_EXPENSE
                : VendorBillLineType::SERVICE
        );

        if (! in_array($type, [
            VendorBillLineType::DIRECT_EXPENSE,
            VendorBillLineType::FIXED_ASSET,
            VendorBillLineType::SERVICE,
        ], true)) {
            throw new InvalidArgumentException("Unsupported vendor bill line type '{$type}' on line {$line->line_number}.");
        }

        return [
            'line_id' => $line->id,
            'line_number' => $line->line_number,
            'line_type' => $type,
            'grn_id' => null,
            'grn_item_id' => null,
            'product_id' => $line->product_id,
            'warehouse_id' => null,
            'received_quantity' => null,
            'previously_billed_quantity' => null,
            'billed_quantity' => (float) $line->quantity,
            'remaining_billable_quantity' => null,
            'grn_unit_valuation' => null,
            'bill_unit_price' => (float) $line->unit_price,
            'line_net' => $lineNet,
            'vat_amount' => (float) $line->vat_amount,
            'ppv' => 0.0,
            'grni_clear_amount' => 0.0,
            'tax_code' => $line->vat_rate,
        ];
    }

    /**
     * @param  array<int, float>  $seenGrnItemQty
     * @return array<string, mixed>
     */
    protected function validateGrnLinkedLine(
        VendorBill $bill,
        VendorBillLine $line,
        float $lineNet,
        array $seenGrnItemQty,
        ?string $explicit
    ): array {
        if ($explicit && $explicit !== VendorBillLineType::GRN_INVENTORY) {
            throw new InvalidArgumentException(
                "Bill line {$line->line_number} has grn_item_id but line_type '{$explicit}' is not grn_inventory."
            );
        }

        $grnItem = $line->grnItem;
        if (! $grnItem) {
            throw new InvalidArgumentException(
                "Bill line {$line->line_number} references missing GRN item {$line->grn_item_id}."
            );
        }

        $grn = $grnItem->goodsReceivedNote;
        if (! $grn || $grn->status !== 'posted') {
            throw new InvalidArgumentException(
                "Bill line {$line->line_number} must link to a posted GRN item."
            );
        }

        if ($bill->goods_received_note_id && (int) $bill->goods_received_note_id !== (int) $grn->id) {
            // Multi-GRN bills omit a single header or leave it null; if header is set it must match.
            // Allow multi-GRN when header is null; when header set, all items must belong to it unless we clear that rule.
            // User asked for multiple GRNs on one bill — so header may be the "primary" GRN or null.
            // Only enforce match when bill was created from a single GRN and all lines should match that GRN.
            // For multi-GRN, goods_received_note_id should be null. If set and mismatches, reject.
            throw new InvalidArgumentException(
                "Bill line {$line->line_number} GRN item belongs to GRN {$grn->id}, but bill header references GRN {$bill->goods_received_note_id}. ".
                'For multiple GRNs on one bill, leave goods_received_note_id empty and allocate each line via grn_item_id.'
            );
        }

        if ($line->product_id && (int) $line->product_id !== (int) $grnItem->product_id) {
            throw new InvalidArgumentException(
                "Bill line {$line->line_number} product does not match GRN item product."
            );
        }

        if (! $line->product_id) {
            throw new InvalidArgumentException(
                "GRN-linked bill line {$line->line_number} must include product_id."
            );
        }

        $qty = round((float) $line->quantity, 4);
        if ($qty <= 0) {
            throw new InvalidArgumentException("Bill line {$line->line_number} quantity must be greater than zero.");
        }

        $received = (float) $grnItem->quantity_received;
        $returned = (float) $grnItem->quantity_returned;
        $previouslyBilled = (float) $grnItem->quantity_billed;
        $alreadyOnThisBill = (float) ($seenGrnItemQty[(int) $grnItem->id] ?? 0);
        $available = round($received - $returned - $previouslyBilled - $alreadyOnThisBill, 4);

        if ($qty > $available + 0.0001) {
            throw new InvalidArgumentException(
                "Bill quantity ({$qty}) exceeds remaining billable GRN quantity ({$available}) for GRN item {$grnItem->id}."
            );
        }

        $grnUnit = (float) $grnItem->unit_cost;
        $grniClear = round($qty * $grnUnit, 4);
        $ppv = round($lineNet - $grniClear, 4);

        return [
            'line_id' => $line->id,
            'line_number' => $line->line_number,
            'line_type' => VendorBillLineType::GRN_INVENTORY,
            'grn_id' => $grn->id,
            'grn_item_id' => $grnItem->id,
            'product_id' => $line->product_id,
            'warehouse_id' => $grnItem->warehouse_id ?? $grn->warehouse_id,
            'received_quantity' => $received,
            'previously_billed_quantity' => $previouslyBilled,
            'billed_quantity' => $qty,
            'remaining_billable_quantity' => round($available - $qty, 4),
            'grn_unit_valuation' => $grnUnit,
            'bill_unit_price' => (float) $line->unit_price,
            'line_net' => $lineNet,
            'vat_amount' => (float) $line->vat_amount,
            'ppv' => $ppv,
            'grni_clear_amount' => $grniClear,
            'tax_code' => $line->vat_rate,
        ];
    }
}
