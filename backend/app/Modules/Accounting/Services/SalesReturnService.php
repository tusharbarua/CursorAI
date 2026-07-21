<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\CreditNoteLine;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SalesReturnService
{
    public const SETTLEMENT_REDUCE_AR = 'reduce_ar';

    public const SETTLEMENT_CUSTOMER_CREDIT = 'customer_credit';

    public function __construct(
        protected AccountingPostingService $posting,
        protected StockService $stock
    ) {}

    public function processReturn(Invoice $invoice, int $userId, array $data): CreditNote
    {
        if (! $invoice->journal_entry_id) {
            throw new InvalidArgumentException('Invoice must be posted before processing a sales return.');
        }

        return DB::transaction(function () use ($invoice, $userId, $data) {
            $invoice = $invoice->load(['lines.product']);
            $lines = $data['lines'] ?? [];
            $settlement = $data['settlement'] ?? self::SETTLEMENT_REDUCE_AR;
            $creditDate = $data['credit_date'] ?? now()->toDateString();

            if ($lines === []) {
                $data['subtotal'] = $data['subtotal'] ?? $invoice->subtotal;
                $data['vat_amount'] = $data['vat_amount'] ?? $invoice->vat_amount;

                return $this->processFinancialOnlyReturn($invoice, $userId, $data);
            }

            $this->assertSettlementValid($invoice, $settlement);

            $totals = ['subtotal' => 0.0, 'vat_amount' => 0.0, 'cogs' => 0.0];
            $preparedLines = [];

            foreach ($lines as $index => $line) {
                $prepared = $this->prepareLine($invoice, $line, $index + 1);
                $totals['subtotal'] = round($totals['subtotal'] + $prepared['subtotal'], 4);
                $totals['vat_amount'] = round($totals['vat_amount'] + $prepared['vat_amount'], 4);
                $totals['cogs'] = round($totals['cogs'] + $prepared['cogs_amount'], 4);
                $preparedLines[] = $prepared;
            }

            $creditNote = CreditNote::create([
                'organization_id' => $invoice->organization_id,
                'credit_note_number' => $this->generateCreditNoteNumber($invoice->organization_id),
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'credit_date' => $creditDate,
                'subtotal' => $totals['subtotal'],
                'vat_amount' => $totals['vat_amount'],
                'total_amount' => round($totals['subtotal'] + $totals['vat_amount'], 4),
                'reason' => $data['reason'] ?? null,
                'status' => 'posted',
                'settlement' => $settlement,
                'created_by' => $userId,
            ]);

            $journal = $this->posting->postSalesReturn(
                $invoice->organization_id,
                $userId,
                $creditNote->id,
                $creditNote->credit_note_number,
                $creditDate,
                $totals['subtotal'],
                $totals['vat_amount'],
                $settlement,
                $invoice->customer_id,
                $invoice->project_id
            );

            $inventoryJournalId = null;
            if ($totals['cogs'] > 0) {
                $cogsJournal = $this->posting->postCogsReversal(
                    $invoice->organization_id,
                    $userId,
                    $creditNote->id,
                    $creditNote->credit_note_number,
                    $creditDate,
                    $totals['cogs'],
                    $invoice->project_id
                );
                $inventoryJournalId = $cogsJournal->id;
            }

            foreach ($preparedLines as $prepared) {
                $stockMovementId = null;
                if ($prepared['product_id'] && $prepared['quantity'] > 0 && $prepared['cogs_amount'] > 0) {
                    $movement = $this->stock->stockReturn(
                        $invoice->organization_id,
                        $userId,
                        [
                            'warehouse_id' => $prepared['warehouse_id'],
                            'product_id' => $prepared['product_id'],
                            'quantity' => $prepared['quantity'],
                            'unit_cost' => $prepared['historical_unit_cost'],
                            'reference_type' => CreditNote::class,
                            'reference_id' => $creditNote->id,
                            'notes' => "Sales return {$creditNote->credit_note_number}",
                        ]
                    );
                    $stockMovementId = $movement->id;
                }

                CreditNoteLine::create(array_merge($prepared['line_data'], [
                    'credit_note_id' => $creditNote->id,
                    'stock_movement_id' => $stockMovementId,
                ]));
            }

            $creditNote->update([
                'journal_entry_id' => $journal->id,
                'inventory_journal_entry_id' => $inventoryJournalId,
            ]);

            $this->applyInvoiceBalance($invoice, $creditNote, $settlement);

            return $creditNote->load(['lines', 'journalEntry', 'invoice', 'customer']);
        });
    }

    /**
     * Idempotent retry wrapper for API callers.
     */
    public function processReturnIdempotent(Invoice $invoice, int $userId, array $data, ?string $clientKey = null): CreditNote
    {
        if ($clientKey) {
            $existing = CreditNote::query()
                ->where('organization_id', $invoice->organization_id)
                ->where('reason', 'like', "%idempotency:{$clientKey}%")
                ->first();
            if ($existing) {
                return $existing->load(['lines', 'journalEntry']);
            }
            $data['reason'] = trim(($data['reason'] ?? '')." idempotency:{$clientKey}");
        }

        return $this->processReturn($invoice, $userId, $data);
    }

    protected function processFinancialOnlyReturn(Invoice $invoice, int $userId, array $data): CreditNote
    {
        $subtotal = (float) ($data['subtotal'] ?? $invoice->subtotal);
        $vatAmount = (float) ($data['vat_amount'] ?? 0);
        $settlement = $data['settlement'] ?? self::SETTLEMENT_REDUCE_AR;
        $creditDate = $data['credit_date'] ?? now()->toDateString();

        $this->assertSettlementValid($invoice, $settlement);

        $creditNote = CreditNote::create([
            'organization_id' => $invoice->organization_id,
            'credit_note_number' => $this->generateCreditNoteNumber($invoice->organization_id),
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'credit_date' => $creditDate,
            'subtotal' => $subtotal,
            'vat_amount' => $vatAmount,
            'total_amount' => round($subtotal + $vatAmount, 4),
            'reason' => $data['reason'] ?? null,
            'status' => 'posted',
            'settlement' => $settlement,
            'created_by' => $userId,
        ]);

        $journal = $this->posting->postSalesReturn(
            $invoice->organization_id,
            $userId,
            $creditNote->id,
            $creditNote->credit_note_number,
            $creditDate,
            $subtotal,
            $vatAmount,
            $settlement,
            $invoice->customer_id,
            $invoice->project_id
        );

        $creditNote->update(['journal_entry_id' => $journal->id]);
        $this->applyInvoiceBalance($invoice, $creditNote, $settlement);

        return $creditNote->load(['journalEntry', 'invoice', 'customer']);
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    protected function prepareLine(Invoice $invoice, array $line, int $lineNumber): array
    {
        $invoiceLine = isset($line['invoice_line_id'])
            ? $invoice->lines->firstWhere('id', $line['invoice_line_id'])
            : null;

        if (! $invoiceLine && isset($line['product_id'])) {
            $invoiceLine = $invoice->lines->firstWhere('product_id', $line['product_id']);
        }

        if (! $invoiceLine) {
            throw new InvalidArgumentException('Invoice line not found for return.');
        }

        $quantity = round((float) ($line['quantity'] ?? 0), 4);
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Return quantity must be greater than zero.');
        }

        $delivered = $this->deliveredQuantity($invoice, $invoiceLine);
        $alreadyReturned = $this->returnedQuantity($invoice, $invoiceLine);
        if ($quantity + $alreadyReturned > $delivered + 0.0001) {
            throw new InvalidArgumentException(
                "Return quantity ({$quantity}) exceeds deliverable quantity ({$delivered}) for line {$invoiceLine->id}."
            );
        }

        $ratio = min(1, $quantity / max((float) $invoiceLine->quantity, 0.0001));
        $lineSubtotal = round((float) $invoiceLine->line_total * $ratio, 4);
        $lineVat = round((float) $invoiceLine->vat_amount * $ratio, 4);
        $unitPrice = $quantity > 0 ? round($lineSubtotal / $quantity, 4) : 0;

        $cogsAmount = 0.0;
        $historicalUnitCost = 0.0;
        $warehouseId = $line['warehouse_id'] ?? null;

        if ($invoiceLine->product_id) {
            [$cogsAmount, $historicalUnitCost, $warehouseId] = $this->resolveHistoricalCost(
                $invoice,
                (int) $invoiceLine->product_id,
                $quantity,
                $warehouseId ? (int) $warehouseId : null
            );
        }

        return [
            'product_id' => $invoiceLine->product_id,
            'warehouse_id' => $warehouseId,
            'quantity' => $quantity,
            'subtotal' => $lineSubtotal,
            'vat_amount' => $lineVat,
            'cogs_amount' => $cogsAmount,
            'historical_unit_cost' => $historicalUnitCost,
            'line_data' => [
                'organization_id' => $invoice->organization_id,
                'invoice_line_id' => $invoiceLine->id,
                'product_id' => $invoiceLine->product_id,
                'warehouse_id' => $warehouseId,
                'line_number' => $lineNumber,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'vat_rate' => (float) $invoiceLine->vat_rate,
                'subtotal' => $lineSubtotal,
                'vat_amount' => $lineVat,
                'line_total' => round($lineSubtotal + $lineVat, 4),
                'cogs_amount' => $cogsAmount,
            ],
        ];
    }

    protected function deliveredQuantity(Invoice $invoice, InvoiceLine $line): float
    {
        if (! $line->product_id) {
            return (float) $line->quantity;
        }

        $issued = (float) StockMovement::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('product_id', $line->product_id)
            ->where('movement_type', 'issue')
            ->where('reference_type', Invoice::class)
            ->where('reference_id', $invoice->id)
            ->sum('quantity');

        if ($issued > 0) {
            return $issued;
        }

        return (float) $line->quantity;
    }

    protected function returnedQuantity(Invoice $invoice, InvoiceLine $line): float
    {
        return (float) CreditNoteLine::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_line_id', $line->id)
            ->whereHas('creditNote', fn ($q) => $q->where('invoice_id', $invoice->id)->where('status', 'posted'))
            ->sum('quantity');
    }

    /**
     * @return array{0: float, 1: float, 2: int|null}
     */
    protected function resolveHistoricalCost(Invoice $invoice, int $productId, float $quantity, ?int $warehouseId): array
    {
        $query = StockMovement::query()
            ->where('organization_id', $invoice->organization_id)
            ->where('product_id', $productId)
            ->where('movement_type', 'issue')
            ->where('reference_type', Invoice::class)
            ->where('reference_id', $invoice->id)
            ->orderBy('id');

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        $issues = $query->get();
        if ($issues->isEmpty()) {
            return [0.0, 0.0, $warehouseId];
        }

        $remaining = $quantity;
        $totalCost = 0.0;
        $resolvedWarehouse = $warehouseId ?? (int) $issues->first()->warehouse_id;

        foreach ($issues as $issue) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, (float) $issue->quantity);
            $totalCost = round($totalCost + ($take * (float) $issue->unit_cost), 4);
            $remaining = round($remaining - $take, 4);
            $resolvedWarehouse = (int) $issue->warehouse_id;
        }

        $unitCost = $quantity > 0 ? round($totalCost / $quantity, 4) : 0;

        return [$totalCost, $unitCost, $resolvedWarehouse];
    }

    protected function assertSettlementValid(Invoice $invoice, string $settlement): void
    {
        if ($settlement === self::SETTLEMENT_REDUCE_AR && (float) $invoice->balance_amount <= 0) {
            throw new InvalidArgumentException(
                'Invoice has no open balance. Use customer_credit settlement for fully paid invoices.'
            );
        }
    }

    protected function applyInvoiceBalance(Invoice $invoice, CreditNote $creditNote, string $settlement): void
    {
        $totalAmount = (float) $creditNote->total_amount;
        $newBalance = max(0, round((float) $invoice->balance_amount - $totalAmount, 4));

        $status = $invoice->status;
        if ($settlement === self::SETTLEMENT_CUSTOMER_CREDIT || $newBalance <= 0) {
            $status = in_array($invoice->status, ['paid', 'partially_paid'], true) ? 'refunded' : $invoice->status;
        }

        $invoice->update([
            'credit_note_id' => $creditNote->id,
            'balance_amount' => $newBalance,
            'status' => $status,
        ]);
    }

    protected function generateCreditNoteNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "CN-{$year}-";
        $last = CreditNote::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('credit_note_number', 'like', "{$prefix}%")
            ->orderByDesc('credit_note_number')
            ->value('credit_note_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
