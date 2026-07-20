<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;

class InventoryControlService
{
    public function __construct(
        protected AccountMappingService $mappings,
        protected GeneralLedgerService $ledger,
        protected StockService $stock
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(int $organizationId, ?string $asOf = null): array
    {
        $asOf = $asOf ?: now()->toDateString();

        $inventoryAccount = $this->mappings->find($organizationId, AccountMapping::KEY_INVENTORY);
        $tb = $this->ledger->trialBalance($organizationId, $asOf)->keyBy('account_id');

        $glBalance = $inventoryAccount
            ? $this->signedFromTb($tb->get($inventoryAccount->id), $inventoryAccount)
            : 0.0;

        $valuation = $this->valuationByItemAndWarehouse($organizationId);
        $subledgerBalance = round((float) $valuation['grand_total_value'], 4);

        $unpostedMovements = $this->unpostedMovements($organizationId, $asOf);
        $movementsWithoutJournals = $this->movementsWithoutJournals($organizationId, $asOf);
        $journalsWithoutMovements = $this->journalsWithoutMovements($organizationId, $asOf);
        $negativeInventory = $this->negativeInventory($organizationId);

        $difference = round($glBalance - $subledgerBalance, 4);

        return [
            'as_of' => $asOf,
            'inventory_account' => $inventoryAccount ? [
                'id' => $inventoryAccount->id,
                'code' => $inventoryAccount->code,
                'name' => $inventoryAccount->name,
            ] : null,
            'gl_balance' => $glBalance,
            'subledger_balance' => $subledgerBalance,
            'difference' => $difference,
            'valuation_by_item_and_warehouse' => $valuation['rows'],
            'warehouse_totals' => $valuation['warehouses'],
            'unposted_inventory_movements' => $unpostedMovements,
            'inventory_movements_without_journals' => $movementsWithoutJournals,
            'journals_without_inventory_movements' => $journalsWithoutMovements,
            'negative_inventory' => $negativeInventory,
            'valuation_date_differences' => $this->valuationDateDifferences($organizationId, $asOf),
            'is_reconciled' => abs($difference) < 0.0001
                && count($unpostedMovements) === 0
                && count($movementsWithoutJournals) === 0
                && count($negativeInventory) === 0,
        ];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, warehouses: list<array<string, mixed>>, grand_total_value: float}
     */
    protected function valuationByItemAndWarehouse(int $organizationId): array
    {
        $levels = StockLevel::query()
            ->where('organization_id', $organizationId)
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->get();

        $rows = $levels->map(function (StockLevel $level) {
            $qty = (float) $level->quantity_on_hand;
            $avg = (float) $level->average_cost;
            $value = round($qty * $avg, 4);

            return [
                'product_id' => $level->product_id,
                'product_sku' => $level->product?->sku,
                'product_name' => $level->product?->name,
                'warehouse_id' => $level->warehouse_id,
                'warehouse_code' => $level->warehouse?->code,
                'warehouse_name' => $level->warehouse?->name,
                'quantity_on_hand' => $qty,
                'average_cost' => $avg,
                'valuation' => $value,
            ];
        })->values()->all();

        $summary = $this->stock->warehouseSummary($organizationId);

        return [
            'rows' => $rows,
            'warehouses' => $summary['warehouses'],
            'grand_total_value' => (float) $summary['grand_total_value'],
        ];
    }

    /**
     * Movements that should post inventory GL but have no journal yet.
     *
     * @return list<array<string, mixed>>
     */
    protected function unpostedMovements(int $organizationId, string $asOf): array
    {
        return StockMovement::query()
            ->where('organization_id', $organizationId)
            ->whereNull('journal_entry_id')
            ->whereDate('movement_at', '<=', $asOf)
            ->whereIn('movement_type', ['receipt', 'issue', 'adjustment'])
            ->where(function ($q) {
                $q->where('reference_type', '!=', \App\Modules\Procurement\Models\GoodsReceivedNote::class)
                    ->orWhereNull('reference_type');
            })
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->orderBy('movement_at')
            ->limit(100)
            ->get()
            ->map(fn (StockMovement $m) => $this->movementPayload($m, 'expected_gl_posting'))
            ->all();
    }

    /**
     * Stock-out/in movements flagged for sale or accounting but missing journal link.
     *
     * @return list<array<string, mixed>>
     */
    protected function movementsWithoutJournals(int $organizationId, string $asOf): array
    {
        return StockMovement::query()
            ->where('organization_id', $organizationId)
            ->whereNull('journal_entry_id')
            ->whereDate('movement_at', '<=', $asOf)
            ->where('movement_type', 'issue')
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->orderBy('movement_at')
            ->limit(100)
            ->get()
            ->map(fn (StockMovement $m) => $this->movementPayload($m, 'missing_journal'))
            ->all();
    }

    /**
     * COGS/inventory journals without a linked stock movement.
     *
     * @return list<array<string, mixed>>
     */
    protected function journalsWithoutMovements(int $organizationId, string $asOf): array
    {
        $inventory = $this->mappings->find($organizationId, AccountMapping::KEY_INVENTORY);
        $cogs = $this->mappings->find($organizationId, AccountMapping::KEY_COGS);
        $accountIds = array_filter([$inventory?->id, $cogs?->id]);

        if ($accountIds === []) {
            return [];
        }

        return JournalEntry::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'posted')
            ->whereDate('entry_date', '<=', $asOf)
            ->where('source_type', StockMovement::class)
            ->whereNotIn('source_id', function ($q) use ($organizationId) {
                $q->select('id')
                    ->from('stock_movements')
                    ->where('organization_id', $organizationId);
            })
            ->orWhere(function ($q) use ($organizationId, $asOf, $accountIds) {
                $q->where('organization_id', $organizationId)
                    ->where('status', 'posted')
                    ->whereDate('entry_date', '<=', $asOf)
                    ->whereHas('lines', fn ($l) => $l->whereIn('account_id', $accountIds))
                    ->whereNull('source_type');
            })
            ->limit(50)
            ->get()
            ->map(fn (JournalEntry $je) => [
                'journal_entry_id' => $je->id,
                'entry_number' => $je->entry_number,
                'entry_date' => $je->entry_date?->format('Y-m-d'),
                'narration' => $je->narration,
                'source_type' => $je->source_type,
                'source_id' => $je->source_id,
                'reason' => 'journal_without_matching_stock_movement',
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function negativeInventory(int $organizationId): array
    {
        return StockLevel::query()
            ->where('organization_id', $organizationId)
            ->where('quantity_on_hand', '<', 0)
            ->with(['product:id,sku,name', 'warehouse:id,code,name'])
            ->get()
            ->map(fn (StockLevel $level) => [
                'product_id' => $level->product_id,
                'product_sku' => $level->product?->sku,
                'product_name' => $level->product?->name,
                'warehouse_id' => $level->warehouse_id,
                'warehouse_code' => $level->warehouse?->code,
                'quantity_on_hand' => (float) $level->quantity_on_hand,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function valuationDateDifferences(int $organizationId, string $asOf): array
    {
        return StockMovement::query()
            ->where('organization_id', $organizationId)
            ->whereDate('movement_at', '>', $asOf)
            ->whereNotNull('journal_entry_id')
            ->with(['product:id,sku,name', 'journalEntry:id,entry_date'])
            ->limit(50)
            ->get()
            ->filter(function (StockMovement $m) use ($asOf) {
                $jeDate = $m->journalEntry?->entry_date?->format('Y-m-d');

                return $jeDate && $jeDate <= $asOf && $m->movement_at->format('Y-m-d') > $asOf;
            })
            ->map(fn (StockMovement $m) => [
                ...$this->movementPayload($m, 'valuation_date_mismatch'),
                'journal_entry_date' => $m->journalEntry?->entry_date?->format('Y-m-d'),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function movementPayload(StockMovement $movement, string $reason): array
    {
        return [
            'stock_movement_id' => $movement->id,
            'movement_number' => $movement->movement_number,
            'movement_type' => $movement->movement_type,
            'movement_at' => $movement->movement_at?->format('Y-m-d H:i:s'),
            'product_id' => $movement->product_id,
            'product_sku' => $movement->product?->sku,
            'warehouse_id' => $movement->warehouse_id,
            'warehouse_code' => $movement->warehouse?->code,
            'quantity' => (float) $movement->quantity,
            'total_cost' => (float) $movement->total_cost,
            'journal_entry_id' => $movement->journal_entry_id,
            'reference_type' => $movement->reference_type,
            'reference_id' => $movement->reference_id,
            'reason' => $reason,
            'drill_down' => [
                'stock_movement_id' => $movement->id,
                'journal_entry_id' => $movement->journal_entry_id,
            ],
        ];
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
