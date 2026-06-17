<?php

namespace App\Modules\Sales\Services;

use App\Modules\Inventory\Models\Product;
use App\Support\PerWattProductPricing;
use App\Support\PerWattTierPricing;
use Illuminate\Support\Collection;

class InstallationPricingService
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    public function applyToLines(array $lines, int $organizationId, ?float $capacityKw = null): array
    {
        $systemWatts = $this->computeSystemWatts($lines, $organizationId, $capacityKw);

        if ($systemWatts <= 0) {
            return $this->applyZeroWattPerWattLines($lines, $organizationId);
        }

        $products = $this->loadProductsForLines($lines, $organizationId);

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id'] ?? null);

            if ($this->isTieredPerWattLine($line, $product)) {
                $tiers = $this->resolveTiers($line, $product);
                $rate = PerWattTierPricing::rateForWatts($systemWatts, $tiers);
                $lines[$index] = $this->buildTieredPerWattLine($line, $systemWatts, $rate, $tiers);

                continue;
            }

            if ($this->isSimplePerWattLine($line, $product)) {
                $rate = (float) ($line['unit_price'] ?? $product?->selling_price ?? 0);
                $lines[$index] = $this->buildSimplePerWattLine($line, $product, $systemWatts, $rate);
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function computeSystemWatts(array $lines, int $organizationId, ?float $capacityKw = null): float
    {
        $fromPanels = $this->computePanelSystemWatts($lines, $organizationId);

        if ($fromPanels > 0) {
            return $fromPanels;
        }

        if ($capacityKw !== null && $capacityKw > 0) {
            return round($capacityKw * 1000, 4);
        }

        return 0.0;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    protected function computePanelSystemWatts(array $lines, int $organizationId): float
    {
        $products = $this->loadProductsForLines($lines, $organizationId);
        $total = 0.0;

        foreach ($lines as $line) {
            $product = $products->get($line['product_id'] ?? null);

            if (! $this->isPanelCapacityLine($line, $product)) {
                continue;
            }

            if ($product?->wattage) {
                $total += (float) ($line['quantity'] ?? 0) * (float) $product->wattage;

                continue;
            }

            $specWattage = $this->panelWattageFromSpecifications($line['specifications'] ?? null);
            if ($specWattage > 0) {
                $total += (float) ($line['quantity'] ?? 0) * $specWattage;
            }
        }

        return round($total, 4);
    }

    protected function isPanelCapacityLine(array $line, ?Product $product): bool
    {
        if (($line['is_optional'] ?? false) === true) {
            return false;
        }

        if ($this->isPerWattPricingLine($line, $product)) {
            return false;
        }

        $specs = is_array($line['specifications'] ?? null) ? $line['specifications'] : [];

        if (($specs['_solar_category'] ?? null) === 'panel') {
            return true;
        }

        if (isset($specs['_panel_wattage'])) {
            return true;
        }

        return $product?->category?->solar_category === 'panel';
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    protected function loadProductsForLines(array $lines, int $organizationId): Collection
    {
        $productIds = collect($lines)
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return collect();
        }

        return Product::query()
            ->with('category')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');
    }

    protected function isPerWattPricingLine(array $line, ?Product $product): bool
    {
        return $this->isTieredPerWattLine($line, $product)
            || $this->isSimplePerWattLine($line, $product);
    }

    protected function isTieredPerWattLine(array $line, ?Product $product): bool
    {
        if (PerWattTierPricing::usesPerWattTieredPricing($line['specifications'] ?? null)) {
            return true;
        }

        if (PerWattTierPricing::usesPerWattTieredPricing($product?->specifications)) {
            return true;
        }

        return $product?->category?->code === 'ITC';
    }

    protected function isSimplePerWattLine(array $line, ?Product $product): bool
    {
        if (PerWattProductPricing::usesSimplePerWattFromLine(is_array($line['specifications'] ?? null) ? $line['specifications'] : null)) {
            return true;
        }

        return PerWattProductPricing::usesPerWattPricing($product);
    }

    /**
     * @return list<array{min_watts: float, max_watts: float|null, rate_per_watt: float}>
     */
    protected function resolveTiers(array $line, ?Product $product): array
    {
        $specs = $line['specifications'] ?? null;

        if (is_array($specs)) {
            $lineTiers = PerWattTierPricing::coerceTiersInput($specs['watt_price_tiers'] ?? null);
            if ($lineTiers !== null) {
                return $lineTiers;
            }
        }

        return PerWattTierPricing::tiersFromSpecifications($product?->specifications);
    }

    /**
     * @param  list<array{min_watts: float, max_watts: float|null, rate_per_watt: float}>  $tiers
     * @return array<string, mixed>
     */
    protected function buildTieredPerWattLine(array $line, float $systemWatts, float $rate, array $tiers): array
    {
        $specifications = is_array($line['specifications'] ?? null) ? $line['specifications'] : [];
        $specifications['pricing_mode'] = PerWattTierPricing::PRICING_MODE;
        $specifications['watt_price_tiers'] = $tiers;
        $specifications['system_watts'] = $systemWatts;
        $specifications['rate_per_watt'] = $rate;
        $specifications['description'] = PerWattTierPricing::SERVICE_DESCRIPTION;

        return array_merge($line, [
            'quantity' => $systemWatts,
            'unit' => 'W',
            'unit_price' => $rate,
            'specifications' => $specifications,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildSimplePerWattLine(array $line, ?Product $product, float $systemWatts, float $rate): array
    {
        $specifications = is_array($line['specifications'] ?? null) ? $line['specifications'] : [];
        $specifications['pricing_method'] = PerWattProductPricing::PRICING_METHOD_PER_WATT;
        $specifications['system_watts'] = $systemWatts;
        $specifications['rate_per_watt'] = $rate;

        return array_merge($line, [
            'quantity' => $systemWatts,
            'unit' => $line['unit'] ?? $product?->unit ?? 'Wp',
            'unit_price' => $rate,
            'specifications' => $specifications,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function applyZeroWattPerWattLines(array $lines, int $organizationId): array
    {
        $products = $this->loadProductsForLines($lines, $organizationId);

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id'] ?? null);

            if ($this->isTieredPerWattLine($line, $product)) {
                $tiers = $this->resolveTiers($line, $product);
                $rate = PerWattTierPricing::rateForWatts(0, $tiers);
                $lines[$index] = $this->buildTieredPerWattLine($line, 0, $rate, $tiers);

                continue;
            }

            if ($this->isSimplePerWattLine($line, $product)) {
                $rate = (float) ($line['unit_price'] ?? $product?->selling_price ?? 0);
                $lines[$index] = $this->buildSimplePerWattLine($line, $product, 0, $rate);
            }
        }

        return $lines;
    }

    protected function panelWattageFromSpecifications(mixed $specifications): float
    {
        if (! is_array($specifications)) {
            return 0.0;
        }

        if (($specifications['_solar_category'] ?? null) !== 'panel' && ! isset($specifications['_panel_wattage'])) {
            return 0.0;
        }

        if (isset($specifications['_panel_wattage'])) {
            return (float) $specifications['_panel_wattage'];
        }

        if (! isset($specifications['wattage'])) {
            return 0.0;
        }

        $raw = (string) $specifications['wattage'];
        $numeric = preg_replace('/[^0-9.]/', '', $raw);

        return $numeric !== '' ? (float) $numeric : 0.0;
    }
}
