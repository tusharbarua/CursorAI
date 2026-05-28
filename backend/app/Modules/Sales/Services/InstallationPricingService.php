<?php

namespace App\Modules\Sales\Services;

use App\Modules\Inventory\Models\Product;
use App\Support\PerWattTierPricing;
use Illuminate\Support\Collection;

class InstallationPricingService
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    public function applyToLines(array $lines, int $organizationId): array
    {
        $systemWatts = $this->computeSystemWatts($lines, $organizationId);

        if ($systemWatts <= 0) {
            return $this->applyZeroWattInstallationLines($lines, $organizationId);
        }

        $products = $this->loadProductsForLines($lines, $organizationId);

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id'] ?? null);

            if (! $this->isInstallationLine($line, $product)) {
                continue;
            }

            $tiers = $this->resolveTiers($line, $product);
            $rate = PerWattTierPricing::rateForWatts($systemWatts, $tiers);

            $lines[$index] = $this->buildInstallationLine($line, $systemWatts, $rate, $tiers);
        }

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function computeSystemWatts(array $lines, int $organizationId): float
    {
        $products = $this->loadProductsForLines($lines, $organizationId);
        $total = 0.0;

        foreach ($lines as $line) {
            if (($line['is_optional'] ?? false) === true) {
                continue;
            }

            $product = $products->get($line['product_id'] ?? null);

            if ($this->isInstallationLine($line, $product)) {
                continue;
            }

            if ($product?->category?->solar_category === 'panel' && $product->wattage) {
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

    protected function isInstallationLine(array $line, ?Product $product): bool
    {
        if (PerWattTierPricing::usesPerWattTieredPricing($line['specifications'] ?? null)) {
            return true;
        }

        if (PerWattTierPricing::usesPerWattTieredPricing($product?->specifications)) {
            return true;
        }

        return $product?->category?->code === 'ITC';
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
    protected function buildInstallationLine(array $line, float $systemWatts, float $rate, array $tiers): array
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
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function applyZeroWattInstallationLines(array $lines, int $organizationId): array
    {
        $products = $this->loadProductsForLines($lines, $organizationId);

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id'] ?? null);

            if (! $this->isInstallationLine($line, $product)) {
                continue;
            }

            $tiers = $this->resolveTiers($line, $product);
            $rate = PerWattTierPricing::rateForWatts(0, $tiers);

            $lines[$index] = $this->buildInstallationLine($line, 0, $rate, $tiers);
        }

        return $lines;
    }

    protected function panelWattageFromSpecifications(mixed $specifications): float
    {
        if (! is_array($specifications)) {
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
