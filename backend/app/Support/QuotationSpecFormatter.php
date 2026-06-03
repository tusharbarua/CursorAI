<?php

namespace App\Support;

class QuotationSpecFormatter
{
    /**
     * Keys stored on quotation lines for pricing logic — never show on customer PDFs.
     *
     * @var list<string>
     */
    private const INTERNAL_SPEC_KEYS = [
        'pricing_mode',
        'pricing_method',
        'watt_price_tiers',
        'system_watts',
        'rate_per_watt',
        'panel_wattage_w',
        'margin_notes',
        'margin',
        'markup',
        'markup_percent',
        'cost_price',
        'standard_cost',
        'internal_notes',
        'calculation_notes',
        'pricing_conditions',
        'pricing_formula',
        'pricing_tiers',
        'tier_logic',
        'admin_verified',
        'verification_notes',
        'hidden_calculation_notes',
    ];

    /** @var array<string, string> */
    private const LABELS = [
        'brand' => 'Brand',
        'model' => 'Model',
        'wattage' => 'Wattage',
        'capacity' => 'Capacity',
        'voltage' => 'Voltage',
        'current_rating' => 'Current Rating',
        'description' => 'Description',
        'cell_type' => 'Cell Type',
        'efficiency' => 'Efficiency',
        'dimensions' => 'Dimensions',
        'weight_kg' => 'Weight',
        'warranty_months' => 'Warranty',
        'sku' => 'SKU',
        'notes' => 'Notes',
        'cycle_life' => 'Cycle Life',
        'dod' => 'DOD',
        'chemistry' => 'Chemistry',
        'mppt_trackers' => 'MPPT Trackers',
        'max_dc_input' => 'Max DC Input',
        'ip_rating' => 'IP Rating',
        'battery_compatible' => 'Battery Compatible',
        'conductor_size' => 'Conductor Size',
        'length_m' => 'Length',
        'temperature_rating' => 'Temperature Rating',
        'uv_resistant' => 'UV Resistant',
        'panel_capacity' => 'Panel Capacity',
        'roof_type' => 'Roof Type',
        'material' => 'Material',
        'wind_load' => 'Wind Load',
        'includes' => 'Includes',
        'wind_zone' => 'Wind Zone',
        'surface_treatment' => 'Surface Treatment',
        'major_components' => 'Major Components',
        'mounting_method' => 'Mounting Method',
        'warranty_years' => 'Warranty',
        'service_life_years' => 'Service Life',
        'material' => 'Material',
        'thickness' => 'Thickness',
    ];

    /** @var list<string> */
    private const ORDER = [
        'brand',
        'model',
        'wattage',
        'capacity',
        'voltage',
        'current_rating',
        'description',
    ];

    public static function label(string $key): string
    {
        $normalized = strtolower(trim($key));

        return self::LABELS[$normalized] ?? ucwords(str_replace('_', ' ', $normalized));
    }

    public static function isInternalSpecKey(string $key): bool
    {
        if (str_starts_with($key, '_')) {
            return true;
        }

        return in_array(strtolower($key), self::INTERNAL_SPEC_KEYS, true);
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function customerFacingSpecifications(?array $specifications): array
    {
        if ($specifications === null || $specifications === []) {
            return [];
        }

        return array_filter(
            $specifications,
            static fn (mixed $value, string $key) => ! self::isInternalSpecKey($key),
            ARRAY_FILTER_USE_BOTH
        );
    }

    public static function formatValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : null;
        }

        if (is_array($value)) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', str_replace(["\r\n", "\r", "\n"], ' ', (string) $value)) ?? '');

        if ($text === '' || str_contains($text, '[object Object]')) {
            return null;
        }

        return $text;
    }

    /**
     * Customer-safe specification rows for PDF / proposal output.
     *
     * @param  array<string, mixed>|null  $specifications
     * @return list<array{label: string, value: string, key: string}>
     */
    public static function entries(?array $specifications): array
    {
        return self::customerEntries($specifications);
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     * @return list<array{label: string, value: string, key: string}>
     */
    public static function customerEntries(?array $specifications): array
    {
        $specifications = self::customerFacingSpecifications($specifications);

        if ($specifications === []) {
            return [];
        }

        $entries = [];
        $used = [];

        foreach (self::ORDER as $key) {
            if (! array_key_exists($key, $specifications)) {
                continue;
            }

            $value = self::formatValue($specifications[$key]);
            if ($value === null) {
                continue;
            }

            $entries[] = [
                'key' => $key,
                'label' => self::label($key),
                'value' => $value,
            ];
            $used[$key] = true;
        }

        $remaining = array_diff_key($specifications, $used);
        ksort($remaining, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($remaining as $key => $rawValue) {
            if (self::isInternalSpecKey((string) $key)) {
                continue;
            }

            $value = self::formatValue($rawValue);
            if ($value === null) {
                continue;
            }

            $entries[] = [
                'key' => (string) $key,
                'label' => self::label((string) $key),
                'value' => $value,
            ];
        }

        return $entries;
    }

    public static function sanitizeLineDescription(string $description, ?array $specifications = null): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $description) ?? '');

        if ($text === '' || str_contains($text, '[object Object]')) {
            $text = '';
        }

        if ($text !== '') {
            return $text;
        }

        $scopeDescription = is_array($specifications)
            ? self::formatValue($specifications['description'] ?? null)
            : null;

        return $scopeDescription ?? 'Solar Energy Item';
    }
}
