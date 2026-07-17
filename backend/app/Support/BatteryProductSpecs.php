<?php

namespace App\Support;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;

class BatteryProductSpecs
{
    /** @var list<string> */
    public const BATTERY_TYPES = ['LiFePO4', 'Lead Acid'];

    /** @var list<string> */
    public const VOLTAGE_LEVEL_TYPES = ['High Voltage', 'Low Voltage'];

    /** @var list<string> */
    public const SPEC_KEYS = [
        'battery_type',
        'voltage_level_type',
        'voltage_v',
        'stored_energy_kwh',
        'usable_energy_kwh',
        'max_charge_discharge_rate_c',
        'recommended_charge_discharge_rate_c',
        'max_charge_current_a',
        'max_discharge_current_a',
        'dod_percent',
        'unit_pack_size_kwh',
        'number_of_packs',
        'eol',
        'life_cycle_cycles',
        'warranty',
        'model_number',
        'manufacturer',
        'origin',
    ];

    /** @var list<string> */
    public const INPUT_KEYS = self::SPEC_KEYS;

    public const QUOTATION_UNIT = 'Pcs';

    public const PRODUCT_UNIT = 'pcs';

    public static function isBatteryCategory(?ProductCategory $category): bool
    {
        if (! $category) {
            return false;
        }

        return $category->code === 'BAT'
            || $category->slug === 'battery-ess'
            || $category->solar_category === 'battery';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $specs = [];

        if (! empty($input['battery_type'])) {
            $specs['battery_type'] = (string) $input['battery_type'];
        }
        if (! empty($input['voltage_level_type'])) {
            $specs['voltage_level_type'] = (string) $input['voltage_level_type'];
        }
        if (isset($input['voltage_v']) && $input['voltage_v'] !== '') {
            $specs['voltage_v'] = (float) $input['voltage_v'];
        }
        if (isset($input['stored_energy_kwh']) && $input['stored_energy_kwh'] !== '') {
            $specs['stored_energy_kwh'] = (float) $input['stored_energy_kwh'];
        }
        if (isset($input['usable_energy_kwh']) && $input['usable_energy_kwh'] !== '') {
            $specs['usable_energy_kwh'] = (float) $input['usable_energy_kwh'];
        }
        if (isset($input['max_charge_discharge_rate_c']) && $input['max_charge_discharge_rate_c'] !== '') {
            $specs['max_charge_discharge_rate_c'] = (float) $input['max_charge_discharge_rate_c'];
        }
        if (isset($input['recommended_charge_discharge_rate_c']) && $input['recommended_charge_discharge_rate_c'] !== '') {
            $specs['recommended_charge_discharge_rate_c'] = (float) $input['recommended_charge_discharge_rate_c'];
        }
        if (isset($input['max_charge_current_a']) && $input['max_charge_current_a'] !== '') {
            $specs['max_charge_current_a'] = (float) $input['max_charge_current_a'];
        }
        if (isset($input['max_discharge_current_a']) && $input['max_discharge_current_a'] !== '') {
            $specs['max_discharge_current_a'] = (float) $input['max_discharge_current_a'];
        }
        if (isset($input['dod_percent']) && $input['dod_percent'] !== '') {
            $specs['dod_percent'] = (float) $input['dod_percent'];
        }
        if (isset($input['unit_pack_size_kwh']) && $input['unit_pack_size_kwh'] !== '') {
            $specs['unit_pack_size_kwh'] = (float) $input['unit_pack_size_kwh'];
        }
        if (isset($input['number_of_packs']) && $input['number_of_packs'] !== '') {
            $specs['number_of_packs'] = (int) $input['number_of_packs'];
        }
        if (! empty($input['eol'])) {
            $specs['eol'] = trim((string) $input['eol']);
        }
        if (isset($input['life_cycle_cycles']) && $input['life_cycle_cycles'] !== '') {
            $specs['life_cycle_cycles'] = (float) $input['life_cycle_cycles'];
        }
        if (! empty($input['warranty'])) {
            $specs['warranty'] = trim((string) $input['warranty']);
        }
        if (! empty($input['model_number'])) {
            $specs['model_number'] = trim((string) $input['model_number']);
        }
        if (! empty($input['manufacturer'])) {
            $specs['manufacturer'] = trim((string) $input['manufacturer']);
        }
        if (! empty($input['origin'])) {
            $specs['origin'] = trim((string) $input['origin']);
        }

        return $specs;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isBatteryLine(?array $specifications): bool
    {
        return self::isBatteryPdfLine($specifications, null);
    }

    /**
     * Detect battery lines for quotation PDF output.
     *
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isBatteryPdfLine(?array $specifications, ?Product $product = null): bool
    {
        if ($product && self::isBatteryCategory($product->category)) {
            return true;
        }

        if (! is_array($specifications)) {
            return false;
        }

        if (($specifications['_solar_category'] ?? null) === 'battery') {
            return true;
        }

        return ! empty($specifications['battery_type']);
    }

    /**
     * Merge quotation line specs with linked product data for PDF display.
     *
     * @param  array<string, mixed>|null  $specifications
     * @return array<string, mixed>
     */
    public static function resolveSpecsForPdf(?array $specifications, ?Product $product = null): array
    {
        $specs = self::mergeLegacySpecs(is_array($specifications) ? $specifications : []);

        if (! $product) {
            return $specs;
        }

        if ($product->brand && empty($specs['manufacturer'])) {
            $specs['manufacturer'] = $product->brand;
        }

        if ($product->model && empty($specs['model_number'])) {
            $specs['model_number'] = $product->model;
        }

        if ($product->description && empty($specs['description'])) {
            $specs['description'] = $product->description;
        }

        if ($product->voltage !== null && $product->voltage !== '' && empty($specs['voltage_v'])) {
            $specs['voltage_v'] = (float) $product->voltage;
        }

        if ($product->capacity !== null && $product->capacity !== '' && empty($specs['stored_energy_kwh'])) {
            $specs['stored_energy_kwh'] = (float) $product->capacity;
        }

        if (is_array($product->specifications)) {
            $productSpecs = self::mergeLegacySpecs($product->specifications);

            foreach (self::SPEC_KEYS as $key) {
                if (
                    (! isset($specs[$key]) || $specs[$key] === '' || $specs[$key] === null)
                    && isset($productSpecs[$key])
                    && $productSpecs[$key] !== ''
                    && $productSpecs[$key] !== null
                ) {
                    $specs[$key] = $productSpecs[$key];
                }
            }
        }

        if (self::isBatteryCategory($product->category)) {
            $specs['_solar_category'] = 'battery';
        }

        return $specs;
    }

    /**
     * @param  array<string, mixed>  $specifications
     * @return array<string, mixed>
     */
    public static function mergeLegacySpecs(array $specifications): array
    {
        if (empty($specifications['model_number']) && ! empty($specifications['model'])) {
            $specifications['model_number'] = $specifications['model'];
        }

        if (empty($specifications['manufacturer']) && ! empty($specifications['brand'])) {
            $specifications['manufacturer'] = $specifications['brand'];
        }

        if (empty($specifications['stored_energy_kwh']) && isset($specifications['capacity']) && $specifications['capacity'] !== '') {
            $specifications['stored_energy_kwh'] = self::parseNumericValue($specifications['capacity']);
        }

        if (empty($specifications['voltage_v']) && isset($specifications['voltage']) && $specifications['voltage'] !== '') {
            $specifications['voltage_v'] = self::parseNumericValue($specifications['voltage']);
        }

        if (empty($specifications['life_cycle_cycles']) && isset($specifications['cycle_life']) && $specifications['cycle_life'] !== '') {
            $specifications['life_cycle_cycles'] = self::parseNumericValue($specifications['cycle_life']);
        }

        if (empty($specifications['battery_type']) && ! empty($specifications['chemistry'])) {
            $specifications['battery_type'] = (string) $specifications['chemistry'];
        }

        return $specifications;
    }

    public static function resolveQuotationUnit(?array $specifications, ?string $fallback = null): string
    {
        return self::isBatteryLine($specifications) ? self::QUOTATION_UNIT : ($fallback ?? 'pcs');
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function compactPdfLine(?array $specifications): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function pdfDescriptionLine(?array $specifications): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     * @return list<array{label: string, value: string, key: string}>
     */
    public static function pdfEntries(?array $specifications): array
    {
        if (! is_array($specifications)) {
            return [];
        }

        $specifications = self::mergeLegacySpecs($specifications);

        $map = [
            'battery_type' => 'Battery type',
            'model_number' => 'Model number',
            'manufacturer' => 'Manufacturer',
            'origin' => 'Origin',
            'voltage_v' => 'Voltage',
            'stored_energy_kwh' => 'Stored Energy',
            'life_cycle_cycles' => 'Lifecycle',
            'warranty' => 'Warranty',
        ];

        $entries = [];

        foreach ($map as $key => $label) {
            if (! isset($specifications[$key]) || $specifications[$key] === '' || $specifications[$key] === null) {
                continue;
            }

            $value = match ($key) {
                'voltage_v' => self::formatNumber($specifications[$key]) . ' V',
                'stored_energy_kwh' => self::formatNumber($specifications[$key]) . ' kWh',
                'life_cycle_cycles' => self::formatNumber($specifications[$key]) . ' Cycles',
                default => (string) $specifications[$key],
            };

            $entries[] = ['key' => $key, 'label' => $label, 'value' => $value];
        }

        $description = trim((string) ($specifications['description'] ?? ''));
        if ($description !== '') {
            $entries[] = ['key' => 'description', 'label' => 'Description', 'value' => $description];
        }

        return $entries;
    }

    protected static function parseNumericValue(mixed $value): float
    {
        $numeric = preg_replace('/[^0-9.]/', '', (string) $value);

        return $numeric !== '' ? (float) $numeric : 0.0;
    }

    protected static function formatNumber(mixed $value): string
    {
        $number = (float) $value;

        return fmod($number, 1.0) === 0.0 ? (string) (int) $number : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }
}
