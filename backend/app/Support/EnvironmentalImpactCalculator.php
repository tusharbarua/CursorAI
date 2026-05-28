<?php

namespace App\Support;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\InstallationPricingService;

class EnvironmentalImpactCalculator
{
    public const KWH_PER_KWP = 1270;

    public const CO2_KG_PER_KWH = 0.72;

    public const KG_CO2_PER_TREE = 21;

    public const KG_CO2_PER_FLIGHT = 2000;

    public function __construct(
        protected InstallationPricingService $installationPricing
    ) {}

    /**
     * @return array{
     *     system_size_kwp: float,
     *     annual_generation_kwh: int,
     *     co2_offset_kg: int,
     *     co2_offset_ton: float,
     *     trees_equivalent: int,
     *     flights_avoided: float
     * }|null
     */
    public function forQuotation(Quotation $quotation): ?array
    {
        $capacityKw = $this->resolveSystemSizeKwp($quotation);

        if ($capacityKw <= 0) {
            return null;
        }

        return $this->fromCapacityKwp($capacityKw);
    }

    /**
     * @return array{
     *     system_size_kwp: float,
     *     annual_generation_kwh: int,
     *     co2_offset_kg: int,
     *     co2_offset_ton: float,
     *     trees_equivalent: int,
     *     flights_avoided: float
     * }
     */
    public function fromCapacityKwp(float $capacityKwp): array
    {
        $capacityKwp = max(0, $capacityKwp);
        $annualGeneration = $capacityKwp * self::KWH_PER_KWP;
        $co2Kg = $annualGeneration * self::CO2_KG_PER_KWH;
        $co2Ton = $co2Kg / 1000;

        return [
            'system_size_kwp' => round($capacityKwp, 2),
            'annual_generation_kwh' => (int) round($annualGeneration),
            'co2_offset_kg' => (int) round($co2Kg),
            'co2_offset_ton' => round($co2Ton, 2),
            'trees_equivalent' => (int) round($co2Kg / self::KG_CO2_PER_TREE),
            'flights_avoided' => round($co2Kg / self::KG_CO2_PER_FLIGHT, 1),
        ];
    }

    public function resolveSystemSizeKwp(Quotation $quotation): float
    {
        $capacityKw = (float) ($quotation->capacity_kw ?? 0);
        if ($capacityKw > 0) {
            return $capacityKw;
        }

        $summary = $quotation->solar_summary;
        if (is_array($summary) && (float) ($summary['capacity_kw'] ?? 0) > 0) {
            return (float) $summary['capacity_kw'];
        }

        $lines = $this->quotationLinesAsArrays($quotation);
        if ($lines === []) {
            return 0.0;
        }

        $systemWatts = $this->installationPricing->computeSystemWatts(
            $lines,
            (int) $quotation->organization_id
        );

        return $systemWatts > 0 ? $systemWatts / 1000 : 0.0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function quotationLinesAsArrays(Quotation $quotation): array
    {
        $lines = [];

        if ($quotation->relationLoaded('itemGroups') && $quotation->itemGroups->isNotEmpty()) {
            foreach ($quotation->itemGroups as $group) {
                foreach ($group->lines->where('is_optional', false) as $line) {
                    $lines[] = $line->only([
                        'product_id', 'quantity', 'specifications', 'is_optional',
                    ]);
                }
            }

            return $lines;
        }

        foreach ($quotation->lines->where('is_optional', false) as $line) {
            $lines[] = $line->only([
                'product_id', 'quantity', 'specifications', 'is_optional',
            ]);
        }

        return $lines;
    }
}
