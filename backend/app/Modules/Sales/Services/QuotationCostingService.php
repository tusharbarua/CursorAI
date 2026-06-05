<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationCosting;
use App\Modules\Sales\Models\QuotationCostingLine;
use Illuminate\Support\Facades\DB;

class QuotationCostingService
{
    public function getForQuotation(Quotation $quotation): QuotationCosting|array
    {
        $costing = QuotationCosting::query()
            ->with(['lines' => fn ($query) => $query->orderBy('sort_order')])
            ->where('quotation_id', $quotation->id)
            ->where('organization_id', $quotation->organization_id)
            ->first();

        if ($costing) {
            return $costing;
        }

        return $this->buildDefaultPayload($quotation);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildDefaultPayload(Quotation $quotation): array
    {
        $quotation->loadMissing(['lines.product']);

        $lines = [];
        $sortOrder = 1;

        foreach ($quotation->lines->where('is_optional', false) as $line) {
            $unitCost = (float) ($line->product?->standard_cost ?? 0);
            $quantity = (float) $line->quantity;
            $lines[] = [
                'id' => null,
                'quotation_line_id' => $line->id,
                'sort_order' => $sortOrder++,
                'item_name' => trim((string) ($line->description ?: $line->product?->name ?: 'Item')),
                'quantity' => $quantity,
                'unit' => $line->unit ?: 'pcs',
                'unit_cost' => $unitCost,
                'total_cost' => round($quantity * $unitCost, 4),
                'source' => QuotationCostingLine::SOURCE_QUOTATION_LINE,
            ];
        }

        $quotationValue = (float) ($quotation->total_amount ?? 0);
        $totalCost = round(array_sum(array_column($lines, 'total_cost')), 4);
        $profit = round($quotationValue - $totalCost, 4);

        return [
            'id' => null,
            'quotation_id' => $quotation->id,
            'total_cost' => $totalCost,
            'quotation_value' => $quotationValue,
            'profit' => $profit,
            'profit_margin_percent' => $this->profitMarginPercent($quotationValue, $profit),
            'lines' => $lines,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => null,
            'updated_at' => null,
            'is_draft' => true,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $linePayloads
     */
    public function save(Quotation $quotation, array $linePayloads, User $user): QuotationCosting
    {
        return DB::transaction(function () use ($quotation, $linePayloads, $user) {
            $quotationValue = (float) ($quotation->total_amount ?? 0);
            $normalizedLines = $this->normalizeLinePayloads($linePayloads);
            $totalCost = round(array_sum(array_column($normalizedLines, 'total_cost')), 4);
            $profit = round($quotationValue - $totalCost, 4);

            $costing = QuotationCosting::query()->firstOrNew([
                'organization_id' => $quotation->organization_id,
                'quotation_id' => $quotation->id,
            ]);

            if (! $costing->exists) {
                $costing->created_by = $user->id;
            }

            $costing->fill([
                'total_cost' => $totalCost,
                'quotation_value' => $quotationValue,
                'profit' => $profit,
                'profit_margin_percent' => $this->profitMarginPercent($quotationValue, $profit),
                'updated_by' => $user->id,
            ]);
            $costing->save();

            $costing->lines()->delete();

            foreach ($normalizedLines as $index => $line) {
                $costing->lines()->create([
                    'organization_id' => $quotation->organization_id,
                    'quotation_line_id' => $line['quotation_line_id'],
                    'sort_order' => $index + 1,
                    'item_name' => $line['item_name'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                    'unit_cost' => $line['unit_cost'],
                    'total_cost' => $line['total_cost'],
                    'source' => $line['source'],
                ]);
            }

            return $costing->load(['lines' => fn ($query) => $query->orderBy('sort_order'), 'creator', 'updater']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $linePayloads
     * @return list<array<string, mixed>>
     */
    protected function normalizeLinePayloads(array $linePayloads): array
    {
        $normalized = [];

        foreach ($linePayloads as $line) {
            $itemName = trim((string) ($line['item_name'] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $quantity = max(0, (float) ($line['quantity'] ?? 0));
            $unitCost = max(0, (float) ($line['unit_cost'] ?? 0));
            $source = (string) ($line['source'] ?? QuotationCostingLine::SOURCE_MANUAL);

            $normalized[] = [
                'quotation_line_id' => isset($line['quotation_line_id']) ? (int) $line['quotation_line_id'] : null,
                'item_name' => $itemName,
                'quantity' => $quantity,
                'unit' => trim((string) ($line['unit'] ?? 'pcs')) ?: 'pcs',
                'unit_cost' => $unitCost,
                'total_cost' => round($quantity * $unitCost, 4),
                'source' => in_array($source, [QuotationCostingLine::SOURCE_QUOTATION_LINE, QuotationCostingLine::SOURCE_MANUAL], true)
                    ? $source
                    : QuotationCostingLine::SOURCE_MANUAL,
            ];
        }

        return $normalized;
    }

    protected function profitMarginPercent(float $quotationValue, float $profit): float
    {
        if ($quotationValue <= 0) {
            return 0.0;
        }

        return round(($profit / $quotationValue) * 100, 4);
    }
}
