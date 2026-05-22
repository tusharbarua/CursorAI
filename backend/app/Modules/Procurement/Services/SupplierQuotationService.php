<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Models\SupplierQuotation;
use App\Modules\Procurement\Models\SupplierQuotationLine;
use App\Modules\Sales\Services\QuotationCalculationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SupplierQuotationService
{
    public function __construct(
        protected QuotationCalculationService $calculator
    ) {}

    public function generateNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "SQ-{$year}-";

        $last = SupplierQuotation::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('quotation_number', 'like', "{$prefix}%")
            ->orderByDesc('quotation_number')
            ->value('quotation_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = SupplierQuotation::query()
            ->where('organization_id', $organizationId)
            ->with(['supplier', 'creator']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('quotation_number', 'ilike', "%{$search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($supplierId = $filters['supplier_id'] ?? null) {
            $query->where('supplier_id', $supplierId);
        }

        if ($rfqId = $filters['rfq_id'] ?? null) {
            $query->where('rfq_id', $rfqId);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): SupplierQuotation
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            $data['quotation_number'] = $data['quotation_number'] ?? $this->generateNumber($organizationId);
            $data['status'] = $data['status'] ?? 'received';

            $totals = $this->recalculateFromLines($lines, $data);
            $data = array_merge($data, $totals);

            $quotation = SupplierQuotation::create($data);
            $this->syncLines($quotation, $lines);

            return $this->loadFull($quotation);
        });
    }

    public function update(SupplierQuotation $quotation, array $data): SupplierQuotation
    {
        if ($quotation->is_selected) {
            throw new InvalidArgumentException('Selected supplier quotations cannot be updated.');
        }

        return DB::transaction(function () use ($quotation, $data) {
            $lines = $data['lines'] ?? null;
            unset($data['lines']);

            if ($lines !== null) {
                $totals = $this->recalculateFromLines($lines, array_merge($quotation->toArray(), $data));
                $data = array_merge($data, $totals);
            }

            $quotation->update($data);

            if ($lines !== null) {
                $this->syncLines($quotation, $lines);
            }

            return $this->loadFull($quotation->fresh());
        });
    }

    public function delete(SupplierQuotation $quotation): void
    {
        if ($quotation->is_selected) {
            throw new InvalidArgumentException('Selected supplier quotations cannot be deleted.');
        }

        $quotation->delete();
    }

    /**
     * @param  array<int, int>  $quotationIds
     * @return array<int, array<string, mixed>>
     */
    public function compareQuotations(int $organizationId, array $quotationIds): array
    {
        $quotations = SupplierQuotation::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', $quotationIds)
            ->with(['supplier', 'lines'])
            ->get();

        if ($quotations->count() < 2) {
            throw new InvalidArgumentException('At least two quotations are required for comparison.');
        }

        $prices = $quotations->pluck('total_amount')->map(fn ($v) => (float) $v);
        $minPrice = $prices->min();
        $maxPrice = $prices->max();

        $deliveryDays = $quotations->pluck('delivery_days')->filter()->map(fn ($v) => (int) $v);
        $minDelivery = $deliveryDays->min() ?? 1;
        $maxDelivery = $deliveryDays->max() ?? 1;

        $warranties = $quotations->pluck('warranty_months')->filter()->map(fn ($v) => (int) $v);
        $minWarranty = $warranties->min() ?? 0;
        $maxWarranty = $warranties->max() ?? 1;

        $terms = $quotations->pluck('payment_terms_days')->filter()->map(fn ($v) => (int) $v);
        $minTerms = $terms->min() ?? 0;
        $maxTerms = $terms->max() ?? 1;

        $results = [];

        foreach ($quotations as $quotation) {
            $priceScore = $this->normalizeScore((float) $quotation->total_amount, (float) $minPrice, (float) $maxPrice, true);
            $deliveryScore = $quotation->delivery_days
                ? $this->normalizeScore((float) $quotation->delivery_days, (float) $minDelivery, (float) $maxDelivery, true)
                : 50;
            $warrantyScore = $quotation->warranty_months
                ? $this->normalizeScore((float) $quotation->warranty_months, (float) $minWarranty, (float) $maxWarranty, false)
                : 50;
            $termsScore = $quotation->payment_terms_days
                ? $this->normalizeScore((float) $quotation->payment_terms_days, (float) $minTerms, (float) $maxTerms, false)
                : 50;

            $score = round($priceScore * 0.45 + $deliveryScore * 0.25 + $warrantyScore * 0.15 + $termsScore * 0.15, 2);

            $quotation->update(['recommendation_score' => $score]);

            $results[] = [
                'quotation' => $this->loadFull($quotation->fresh()),
                'scores' => [
                    'price' => round($priceScore, 2),
                    'delivery' => round($deliveryScore, 2),
                    'warranty' => round($warrantyScore, 2),
                    'payment_terms' => round($termsScore, 2),
                    'total' => $score,
                ],
            ];
        }

        usort($results, fn ($a, $b) => $b['scores']['total'] <=> $a['scores']['total']);

        return $results;
    }

    public function selectQuotation(SupplierQuotation $quotation): SupplierQuotation
    {
        return DB::transaction(function () use ($quotation) {
            SupplierQuotation::query()
                ->where('organization_id', $quotation->organization_id)
                ->when($quotation->rfq_id, fn ($q) => $q->where('rfq_id', $quotation->rfq_id))
                ->when($quotation->purchase_request_id && ! $quotation->rfq_id, fn ($q) => $q->where('purchase_request_id', $quotation->purchase_request_id))
                ->where('id', '!=', $quotation->id)
                ->update(['is_selected' => false, 'status' => 'shortlisted']);

            $quotation->update([
                'is_selected' => true,
                'status' => 'selected',
            ]);

            return $this->loadFull($quotation->fresh());
        });
    }

    public function loadFull(SupplierQuotation $quotation): SupplierQuotation
    {
        return $quotation->load(['supplier', 'lines.product', 'creator']);
    }

    protected function syncLines(SupplierQuotation $quotation, array $lines): void
    {
        $quotation->lines()->delete();

        $vatInclusive = (bool) $quotation->vat_inclusive;
        $totals = $this->calculator->calculateQuotationTotals(
            $lines,
            0,
            $vatInclusive,
            (float) $quotation->vat_rate
        );

        foreach ($lines as $index => $line) {
            $calculated = $totals['lines'][$index] ?? $line;

            SupplierQuotationLine::create([
                'organization_id' => $quotation->organization_id,
                'supplier_quotation_id' => $quotation->id,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'] ?? 1,
                'unit' => $line['unit'] ?? 'pcs',
                'unit_price' => $line['unit_price'] ?? 0,
                'vat_rate' => $line['vat_rate'] ?? $quotation->vat_rate,
                'vat_amount' => $calculated['vat_amount'] ?? 0,
                'line_total' => $calculated['line_total'] ?? 0,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float}
     */
    protected function recalculateFromLines(array $lines, array $quotationData): array
    {
        return $this->calculator->calculateQuotationTotals(
            $lines,
            0,
            (bool) ($quotationData['vat_inclusive'] ?? false),
            (float) ($quotationData['vat_rate'] ?? 15)
        );
    }

    protected function normalizeScore(float $value, float $min, float $max, bool $lowerIsBetter): float
    {
        if ($max <= $min) {
            return 100;
        }

        $normalized = ($value - $min) / ($max - $min);

        if ($lowerIsBetter) {
            return (1 - $normalized) * 100;
        }

        return $normalized * 100;
    }
}
