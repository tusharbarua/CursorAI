<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\GrnItem;
use App\Modules\Procurement\Models\VendorBill;

class GrniSubledgerService
{
    public function __construct(
        protected AccountMappingService $mappings,
        protected GeneralLedgerService $ledger
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(int $organizationId, ?string $asOf = null): array
    {
        $asOf = $asOf ?: now()->toDateString();

        $grniAccount = $this->mappings->find($organizationId, AccountMapping::KEY_GOODS_RECEIVED_NOT_INVOICED);
        $ppvAccount = $this->mappings->find($organizationId, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
        $tb = $this->ledger->trialBalance($organizationId, $asOf)->keyBy('account_id');

        $glBalance = $grniAccount
            ? $this->signedFromTb($tb->get($grniAccount->id), $grniAccount)
            : 0.0;

        $sourceBalance = $this->sourceBalance($organizationId);
        $difference = round($glBalance - $sourceBalance, 4);

        $ppvBalance = $ppvAccount
            ? $this->signedFromTb($tb->get($ppvAccount->id), $ppvAccount)
            : 0.0;

        return [
            'as_of' => $asOf,
            'grni_account' => $grniAccount ? [
                'id' => $grniAccount->id,
                'code' => $grniAccount->code,
                'name' => $grniAccount->name,
            ] : null,
            'source_balance' => $sourceBalance,
            'gl_balance' => $glBalance,
            'difference' => $difference,
            'ppv_account' => $ppvAccount ? [
                'id' => $ppvAccount->id,
                'code' => $ppvAccount->code,
                'name' => $ppvAccount->name,
            ] : null,
            'ppv_balance' => $ppvBalance,
            'received_not_invoiced' => $this->receivedNotInvoiced($organizationId),
            'is_reconciled' => abs($difference) < 0.0001,
        ];
    }

    public function sourceBalance(int $organizationId): float
    {
        $total = 0.0;

        GrnItem::query()
            ->where('organization_id', $organizationId)
            ->whereHas('goodsReceivedNote', fn ($q) => $q->where('status', 'posted'))
            ->with('goodsReceivedNote:id,grn_number,status,journal_entry_id')
            ->get()
            ->each(function (GrnItem $item) use (&$total) {
                // Match GRN GL: only good quantity accrues to Inventory/GRNI.
                // Damaged units are written off physically and are not accrued.
                $received = (float) $item->quantity_received;
                $unbilled = max(0, $received - (float) $item->quantity_returned - (float) $item->quantity_billed);
                if ($unbilled > 0) {
                    $total = round($total + ($unbilled * (float) $item->unit_cost), 4);
                }
            });

        return $total;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function receivedNotInvoiced(int $organizationId): array
    {
        return GrnItem::query()
            ->where('organization_id', $organizationId)
            ->whereHas('goodsReceivedNote', fn ($q) => $q->where('status', 'posted'))
            ->with([
                'product:id,sku,name',
                'warehouse:id,code,name',
                'goodsReceivedNote:id,grn_number,journal_entry_id,received_date',
            ])
            ->get()
            ->filter(function (GrnItem $item) {
                $received = (float) $item->quantity_received;
                $unbilled = $received - (float) $item->quantity_returned - (float) $item->quantity_billed;

                return $unbilled > 0.0001;
            })
            ->map(function (GrnItem $item) {
                $received = (float) $item->quantity_received;
                $unbilled = $received - (float) $item->quantity_returned - (float) $item->quantity_billed;
                $value = round($unbilled * (float) $item->unit_cost, 4);

                return [
                    'grn_item_id' => $item->id,
                    'goods_received_note_id' => $item->goods_received_note_id,
                    'grn_number' => $item->goodsReceivedNote?->grn_number,
                    'received_date' => $item->goodsReceivedNote?->received_date?->format('Y-m-d'),
                    'product_id' => $item->product_id,
                    'product_sku' => $item->product?->sku,
                    'product_name' => $item->product?->name,
                    'warehouse_id' => $item->warehouse_id,
                    'warehouse_code' => $item->warehouse?->code,
                    'unbilled_quantity' => round($unbilled, 4),
                    'unit_cost' => (float) $item->unit_cost,
                    'accrued_value' => $value,
                    'timing_note' => 'valid_received_not_invoiced',
                    'drill_down' => [
                        'goods_received_note_id' => $item->goods_received_note_id,
                        'grn_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'warehouse_id' => $item->warehouse_id,
                        'journal_entry_id' => $item->goodsReceivedNote?->journal_entry_id,
                    ],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Bills with inventory lines but no GRN link (direct inventory purchase).
     *
     * @return list<array<string, mixed>>
     */
    public function billsNotLinkedToGrn(int $organizationId): array
    {
        return VendorBill::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'posted')
            ->whereNull('goods_received_note_id')
            ->whereHas('lines', fn ($q) => $q->whereNotNull('product_id'))
            ->with(['supplier:id,name', 'journalEntry:id,entry_number'])
            ->orderByDesc('bill_date')
            ->limit(100)
            ->get()
            ->map(fn (VendorBill $bill) => [
                'vendor_bill_id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'bill_date' => $bill->bill_date?->format('Y-m-d'),
                'supplier_id' => $bill->supplier_id,
                'supplier_name' => $bill->supplier?->name,
                'total_amount' => (float) $bill->total_amount,
                'timing_note' => 'direct_inventory_purchase_no_grn',
                'drill_down' => [
                    'vendor_bill_id' => $bill->id,
                    'journal_entry_id' => $bill->journal_entry_id,
                    'supplier_id' => $bill->supplier_id,
                ],
            ])
            ->all();
    }

    /**
     * Posted bills linked to GRN that cleared accrual.
     *
     * @return list<array<string, mixed>>
     */
    public function billsLinkedToGrn(int $organizationId): array
    {
        return VendorBill::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'posted')
            ->whereNotNull('goods_received_note_id')
            ->with([
                'supplier:id,name',
                'goodsReceivedNote:id,grn_number',
                'journalEntry:id,entry_number',
            ])
            ->orderByDesc('bill_date')
            ->limit(100)
            ->get()
            ->map(fn (VendorBill $bill) => [
                'vendor_bill_id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'bill_date' => $bill->bill_date?->format('Y-m-d'),
                'goods_received_note_id' => $bill->goods_received_note_id,
                'grn_number' => $bill->goodsReceivedNote?->grn_number,
                'supplier_id' => $bill->supplier_id,
                'supplier_name' => $bill->supplier?->name,
                'total_amount' => (float) $bill->total_amount,
                'timing_note' => 'grn_linked_supplier_bill',
                'drill_down' => [
                    'vendor_bill_id' => $bill->id,
                    'goods_received_note_id' => $bill->goods_received_note_id,
                    'journal_entry_id' => $bill->journal_entry_id,
                    'supplier_id' => $bill->supplier_id,
                ],
            ])
            ->all();
    }

    /**
     * @param  array{debit?:float,credit?:float}|null  $row
     */
    protected function signedFromTb(?array $row, ChartOfAccount $account): float
    {
        if (! $row) {
            return (float) $account->current_balance;
        }

        return $account->isDebitNormal()
            ? round((float) $row['debit'] - (float) $row['credit'], 4)
            : round((float) $row['credit'] - (float) $row['debit'], 4);
    }
}
