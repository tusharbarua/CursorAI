<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\PurchasePriceVarianceService;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillLine;
use App\Modules\Sales\Services\QuotationCalculationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VendorBillService
{
    public function __construct(
        protected QuotationCalculationService $calculator,
        protected AccountingPostingService $posting,
        protected PurchasePriceVarianceService $ppv
    ) {}

    public function generateNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "BILL-{$year}-";

        $last = VendorBill::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('bill_number', 'like', "{$prefix}%")
            ->orderByDesc('bill_number')
            ->value('bill_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = VendorBill::query()
            ->where('organization_id', $organizationId)
            ->with(['supplier', 'creator']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('bill_number', 'ilike', "%{$search}%")
                    ->orWhere('supplier_invoice_no', 'ilike', "%{$search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($supplierId = $filters['supplier_id'] ?? null) {
            $query->where('supplier_id', $supplierId);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): VendorBill
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            $data['bill_number'] = $data['bill_number'] ?? $this->generateNumber($organizationId);
            $data['status'] = $data['status'] ?? 'draft';
            $data['paid_amount'] = $data['paid_amount'] ?? 0;

            $totals = $this->recalculateFromLines($lines, $data);
            $data = array_merge($data, $totals);
            $data['balance_amount'] = $data['total_amount'];

            $bill = VendorBill::create($data);
            $this->syncLines($bill, $lines);

            return $this->loadFull($bill);
        });
    }

    public function createFromGrn(GoodsReceivedNote $grn, int $userId, array $overrides = []): VendorBill
    {
        if ($grn->status !== 'posted') {
            throw new InvalidArgumentException('GRN must be posted before creating a vendor bill.');
        }

        return DB::transaction(function () use ($grn, $userId, $overrides) {
            $grn->load(['items', 'purchaseOrder', 'supplier']);

            $overrideLines = $overrides['lines'] ?? null;
            if ($overrideLines !== null) {
                $lines = $overrideLines;
            } else {
                $lines = $grn->items->map(fn ($item) => [
                    'grn_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'quantity' => max(0, (float) $item->quantity_received
                        - (float) $item->quantity_returned - (float) $item->quantity_billed),
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_cost,
                    'vat_rate' => $grn->purchaseOrder?->vat_rate ?? 15,
                ])->filter(fn ($line) => $line['quantity'] > 0)->values()->all();
            }

            if (empty($lines)) {
                throw new InvalidArgumentException('GRN has no unbilled items for billing.');
            }

            foreach ($lines as $line) {
                if (empty($line['grn_item_id'])) {
                    continue;
                }
                $grnItem = $grn->items->firstWhere('id', $line['grn_item_id']);
                if (! $grnItem) {
                    throw new InvalidArgumentException('GRN item not found for billing line.');
                }
                $available = (float) $grnItem->quantity_received
                    - (float) $grnItem->quantity_returned - (float) $grnItem->quantity_billed;
                if ((float) $line['quantity'] > $available + 0.0001) {
                    throw new InvalidArgumentException(
                        "Bill quantity exceeds unbilled GRN quantity for item {$grnItem->id}."
                    );
                }
            }

            unset($overrides['lines']);

            $paymentTerms = $grn->supplier?->payment_terms_days ?? 30;
            $billDate = $overrides['bill_date'] ?? $grn->received_date->format('Y-m-d');

            $bill = $this->create($grn->organization_id, $userId, array_merge([
                'supplier_id' => $grn->supplier_id ?? $grn->purchaseOrder?->supplier_id,
                'purchase_order_id' => $grn->purchase_order_id,
                'goods_received_note_id' => $grn->id,
                'bill_date' => $billDate,
                'due_date' => $overrides['due_date'] ?? now()->parse($billDate)->addDays($paymentTerms)->toDateString(),
                'vat_rate' => $grn->purchaseOrder?->vat_rate ?? 0,
                'vat_inclusive' => $grn->purchaseOrder?->vat_inclusive ?? false,
                'lines' => $lines,
            ], $overrides));

            if (! $grn->vendor_bill_id) {
                $grn->update(['vendor_bill_id' => $bill->id]);
            }

            return $bill;
        });
    }

    public function postBill(VendorBill $bill, int $userId): VendorBill
    {
        if ($bill->journal_entry_id) {
            throw new InvalidArgumentException('Vendor bill has already been posted.');
        }

        if ($bill->status !== 'draft') {
            throw new InvalidArgumentException('Only draft vendor bills can be posted.');
        }

        return DB::transaction(function () use ($bill, $userId) {
            $bill = $this->loadFull($bill);
            $currency = strtoupper((string) ($bill->currency ?: 'BDT'));
            if ($currency !== 'BDT') {
                throw new InvalidArgumentException(
                    "Only BDT vendor bills can be posted to the ledger until FX posting is enabled. Bill currency: {$currency}"
                );
            }

            $linePayload = $bill->lines->map(fn ($line) => [
                'quantity' => (float) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'vat_rate' => (float) ($line->vat_rate ?? $bill->vat_rate),
            ])->all();
            $totals = $this->recalculateFromLines($linePayload, [
                'vat_inclusive' => $bill->vat_inclusive,
                'vat_rate' => $bill->vat_rate,
            ]);
            $netSubtotal = (float) $totals['subtotal'];
            $vatAmount = (float) $totals['vat_amount'];

            $toInventory = $bill->lines->contains(fn ($line) => ! empty($line->product_id));
            $ppvResolution = $toInventory ? $this->ppv->resolveForBill($bill) : [
                'grni_clear_amount' => null,
                'variance' => 0.0,
            ];

            $taxableForPosting = $ppvResolution['grni_clear_amount'] !== null
                ? (float) $ppvResolution['bill_subtotal']
                : $netSubtotal;

            $journal = $this->posting->postVendorBill(
                $bill->organization_id,
                $userId,
                $bill->id,
                $bill->bill_number,
                $bill->bill_date->format('Y-m-d'),
                $taxableForPosting,
                $vatAmount,
                $toInventory,
                $bill->supplier_id,
                null,
                $currency,
                $ppvResolution['grni_clear_amount'],
                $ppvResolution['variance']
            );

            if ($toInventory && $ppvResolution['grni_clear_amount'] !== null) {
                $this->ppv->markLinesBilled($bill);
            }

            $bill->update([
                'journal_entry_id' => $journal->id,
                'status' => 'posted',
                'balance_amount' => $bill->total_amount,
            ]);

            return $this->loadFull($bill->fresh());
        });
    }

    public function loadFull(VendorBill $bill): VendorBill
    {
        return $bill->load([
            'supplier', 'purchaseOrder', 'goodsReceivedNote', 'journalEntry',
            'creator', 'lines.product', 'lines.grnItem', 'payments.paidBy',
        ]);
    }

    protected function syncLines(VendorBill $bill, array $lines): void
    {
        $bill->lines()->delete();

        $vatInclusive = (bool) $bill->vat_inclusive;
        $totals = $this->calculator->calculateQuotationTotals(
            $lines,
            0,
            $vatInclusive,
            (float) $bill->vat_rate
        );

        foreach ($lines as $index => $line) {
            $calculated = $totals['lines'][$index] ?? $line;

            VendorBillLine::create([
                'organization_id' => $bill->organization_id,
                'vendor_bill_id' => $bill->id,
                'grn_item_id' => $line['grn_item_id'] ?? null,
                'product_id' => $line['product_id'] ?? null,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'description' => $line['description'],
                'quantity' => $line['quantity'] ?? 1,
                'unit' => $line['unit'] ?? 'pcs',
                'unit_price' => $line['unit_price'] ?? 0,
                'vat_rate' => $line['vat_rate'] ?? $bill->vat_rate,
                'vat_amount' => $calculated['vat_amount'] ?? 0,
                'line_total' => $calculated['line_total'] ?? 0,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float}
     */
    protected function recalculateFromLines(array $lines, array $billData): array
    {
        return $this->calculator->calculateQuotationTotals(
            $lines,
            0,
            (bool) ($billData['vat_inclusive'] ?? false),
            (float) ($billData['vat_rate'] ?? 15)
        );
    }
}
