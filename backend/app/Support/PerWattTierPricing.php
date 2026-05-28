<?php

namespace App\Support;

class PerWattTierPricing
{
    public const PRICING_MODE = 'per_watt_tiered';

    public const SERVICE_DESCRIPTION = 'Project Analysis, Engineering Design, System Integration, Commissioning';

    /**
     * @return list<array{min_watts: float, max_watts: float|null, rate_per_watt: float}>
     */
    public static function defaultTiers(): array
    {
        return [
            ['min_watts' => 0, 'max_watts' => 6000, 'rate_per_watt' => 7.00],
            ['min_watts' => 6001, 'max_watts' => 10000, 'rate_per_watt' => 6.50],
            ['min_watts' => 10001, 'max_watts' => 20000, 'rate_per_watt' => 6.00],
            ['min_watts' => 20001, 'max_watts' => 40000, 'rate_per_watt' => 5.00],
            ['min_watts' => 40001, 'max_watts' => 50000, 'rate_per_watt' => 5.00],
            ['min_watts' => 50001, 'max_watts' => 100000, 'rate_per_watt' => 4.50],
            ['min_watts' => 100001, 'max_watts' => 200000, 'rate_per_watt' => 4.00],
            ['min_watts' => 200001, 'max_watts' => null, 'rate_per_watt' => 3.00],
        ];
    }

    /**
     * @param  list<array{min_watts: float|int, max_watts: float|int|null, rate_per_watt: float|int}>  $tiers
     */
    public static function rateForWatts(float $totalWatts, array $tiers): float
    {
        $watts = max(0, $totalWatts);

        foreach ($tiers as $tier) {
            $min = (float) ($tier['min_watts'] ?? 0);
            $max = array_key_exists('max_watts', $tier) && $tier['max_watts'] !== null
                ? (float) $tier['max_watts']
                : null;
            $rate = (float) ($tier['rate_per_watt'] ?? 0);

            if ($watts >= $min && ($max === null || $watts <= $max)) {
                return $rate;
            }
        }

        $last = end($tiers);

        return (float) ($last['rate_per_watt'] ?? 0);
    }

    /**
     * @param  mixed  $specifications
     * @return list<array{min_watts: float, max_watts: float|null, rate_per_watt: float}>
     */
    public static function tiersFromSpecifications(mixed $specifications): array
    {
        if (! is_array($specifications)) {
            return self::defaultTiers();
        }

        $tiers = self::coerceTiersInput($specifications['watt_price_tiers'] ?? null);

        return $tiers ?? self::defaultTiers();
    }

    /**
     * @return list<array{min_watts: float, max_watts: float|null, rate_per_watt: float}>|null
     */
    public static function coerceTiersInput(mixed $rawTiers): ?array
    {
        if ($rawTiers === null || $rawTiers === '') {
            return null;
        }

        if (is_string($rawTiers)) {
            if (str_contains($rawTiers, '[object Object]')) {
                return null;
            }

            $decoded = json_decode($rawTiers, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $rawTiers = $decoded;
            } else {
                return null;
            }
        }

        if ($rawTiers instanceof \stdClass) {
            $rawTiers = (array) $rawTiers;
        }

        if (! is_array($rawTiers) || count($rawTiers) === 0) {
            return null;
        }

        return self::normalizeTiers($rawTiers);
    }

    /**
     * @param  array<int|string, mixed>  $rawTiers
     * @return list<array{min_watts: float, max_watts: float|null, rate_per_watt: float}>
     */
    public static function normalizeTiers(array $rawTiers): array
    {
        $normalized = [];

        foreach ($rawTiers as $tier) {
            if ($tier instanceof \stdClass) {
                $tier = (array) $tier;
            }

            if (! is_array($tier)) {
                continue;
            }

            $normalized[] = [
                'min_watts' => (float) ($tier['min_watts'] ?? 0),
                'max_watts' => array_key_exists('max_watts', $tier) && $tier['max_watts'] !== null && $tier['max_watts'] !== ''
                    ? (float) $tier['max_watts']
                    : null,
                'rate_per_watt' => (float) ($tier['rate_per_watt'] ?? 0),
            ];
        }

        usort($normalized, fn (array $a, array $b) => $a['min_watts'] <=> $b['min_watts']);

        return $normalized ?: self::defaultTiers();
    }

    public static function usesPerWattTieredPricing(mixed $specifications): bool
    {
        return is_array($specifications)
            && ($specifications['pricing_mode'] ?? null) === self::PRICING_MODE;
    }
}
