<?php

namespace App\Support;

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

        return $category->code === 'BAT' || $category->solar_category === 'battery';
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
        if (! is_array($specifications)) {
            return false;
        }

        if (($specifications['_solar_category'] ?? null) === 'battery') {
            return true;
        }

        return ! empty($specifications['battery_type']);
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
        if (! is_array($specifications)) {
            return null;
        }

        $parts = [];

        if (! empty($specifications['battery_type'])) {
            $parts[] = 'Type: ' . $specifications['battery_type'];
        }
        if (! empty($specifications['voltage_v'])) {
            $parts[] = 'Voltage: ' . self::formatNumber($specifications['voltage_v']) . 'V';
        }
        if (! empty($specifications['stored_energy_kwh'])) {
            $parts[] = 'Stored Energy: ' . self::formatNumber($specifications['stored_energy_kwh']) . 'kWh';
        }
        if (! empty($specifications['usable_energy_kwh'])) {
            $parts[] = 'Usable Energy: ' . self::formatNumber($specifications['usable_energy_kwh']) . 'kWh';
        }
        if (! empty($specifications['dod_percent'])) {
            $parts[] = 'DoD: ' . self::formatNumber($specifications['dod_percent']) . '%';
        }
        if (! empty($specifications['life_cycle_cycles'])) {
            $parts[] = 'Life Cycle: ' . self::formatNumber($specifications['life_cycle_cycles']) . ' Cycles';
        }
        if (! empty($specifications['warranty'])) {
            $parts[] = 'Warranty: ' . $specifications['warranty'];
        }
        if (! empty($specifications['manufacturer'])) {
            $parts[] = 'Manufacturer: ' . $specifications['manufacturer'];
        }

        return $parts !== [] ? implode(' | ', $parts) : null;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function pdfDescriptionLine(?array $specifications): ?string
    {
        if (! is_array($specifications)) {
            return null;
        }

        $description = trim((string) ($specifications['description'] ?? ''));

        return $description !== '' ? 'Description: ' . $description : null;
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

        $map = [
            'battery_type' => 'Battery Type',
            'voltage_level_type' => 'Voltage Level',
            'voltage_v' => 'Voltage',
            'stored_energy_kwh' => 'Energy',
            'usable_energy_kwh' => 'Usable Energy',
            'max_charge_discharge_rate_c' => 'Max Charge/Discharge Rate',
            'recommended_charge_discharge_rate_c' => 'Recommended Charge/Discharge Rate',
            'max_charge_current_a' => 'Max Charge Current',
            'max_discharge_current_a' => 'Max Discharge Current',
            'dod_percent' => 'DoD',
            'unit_pack_size_kwh' => 'Unit Pack Size',
            'number_of_packs' => 'Number of Packs',
            'eol' => 'EoL',
            'life_cycle_cycles' => 'Life Cycle',
            'warranty' => 'Warranty',
            'model_number' => 'Model Number',
            'manufacturer' => 'Manufacturer',
            'origin' => 'Origin',
        ];

        $entries = [];

        foreach ($map as $key => $label) {
            if (empty($specifications[$key]) && ! isset($specifications[$key])) {
                continue;
            }
            if ($specifications[$key] === '' || $specifications[$key] === null) {
                continue;
            }

            $value = match ($key) {
                'voltage_v' => self::formatNumber($specifications[$key]) . ' V',
                'stored_energy_kwh', 'usable_energy_kwh', 'unit_pack_size_kwh' => self::formatNumber($specifications[$key]) . ' kWh',
                'max_charge_discharge_rate_c', 'recommended_charge_discharge_rate_c' => self::formatNumber($specifications[$key]) . ' C',
                'max_charge_current_a', 'max_discharge_current_a' => self::formatNumber($specifications[$key]) . ' A',
                'dod_percent' => self::formatNumber($specifications[$key]) . ' %',
                'life_cycle_cycles' => self::formatNumber($specifications[$key]) . ' Cycles',
                'number_of_packs' => (string) (int) $specifications[$key],
                default => (string) $specifications[$key],
            };

            $entries[] = ['key' => $key, 'label' => $label, 'value' => $value];
        }

        return $entries;
    }

    protected static function formatNumber(mixed $value): string
    {
        $number = (float) $value;

        return fmod($number, 1.0) === 0.0 ? (string) (int) $number : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }
}
