<?php

namespace App\Support;

use App\Modules\Inventory\Models\ProductCategory;

class InverterProductSpecs
{
    /** @var list<string> */
    public const INVERTER_TYPES = ['Ongrid', 'Hybrid', 'Offgrid'];

    /** @var list<string> */
    public const HYBRID_VOLTAGE_LEVELS = ['hybrid-low-voltage', 'hybrid-high-voltage'];

    /** @var list<string> */
    public const SPEC_KEYS = [
        'inverter_type',
        'hybrid_voltage_level',
        'model',
        'brand',
        'origin',
        'capacity_kw',
        'mppt_count',
        'strings_per_inverter',
        'max_dc_input_current_per_mppt_a',
        'max_output_current_a',
        'max_input_voltage_v',
        'rated_input_voltage_v',
        'mppt_voltage_range',
        'output_voltage_v',
        'ip_rating',
        'communication',
        'battery_input_voltage_v',
        'backup_power_capacity_kw',
    ];

    /** @var list<string> */
    public const CONDITIONAL_SPEC_KEYS = [
        'battery_input_voltage_v',
        'backup_power_capacity_kw',
    ];

    /** @var list<string> */
    public const INPUT_KEYS = self::SPEC_KEYS;

    public static function isInverterCategory(?ProductCategory $category): bool
    {
        if (! $category) {
            return false;
        }

        return $category->code === 'INV'
            || $category->slug === 'inverter'
            || $category->solar_category === 'inverter';
    }

    public static function showsBatteryFields(?string $inverterType): bool
    {
        return in_array($inverterType, ['Hybrid', 'Offgrid'], true);
    }

    public static function showsHybridVoltageField(?string $inverterType): bool
    {
        return $inverterType === 'Hybrid';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $specs = [];
        $inverterType = ! empty($input['inverter_type']) ? (string) $input['inverter_type'] : null;

        if ($inverterType) {
            $specs['inverter_type'] = $inverterType;
        }
        if (self::showsHybridVoltageField($inverterType) && ! empty($input['hybrid_voltage_level'])) {
            $hybridVoltageLevel = (string) $input['hybrid_voltage_level'];
            if (in_array($hybridVoltageLevel, self::HYBRID_VOLTAGE_LEVELS, true)) {
                $specs['hybrid_voltage_level'] = $hybridVoltageLevel;
            }
        }
        if (! empty($input['model'])) {
            $specs['model'] = trim((string) $input['model']);
        }
        if (! empty($input['brand'])) {
            $specs['brand'] = trim((string) $input['brand']);
        }
        if (! empty($input['origin'])) {
            $specs['origin'] = trim((string) $input['origin']);
        }
        if (isset($input['capacity_kw']) && $input['capacity_kw'] !== '') {
            $specs['capacity_kw'] = (float) $input['capacity_kw'];
        }
        if (isset($input['mppt_count']) && $input['mppt_count'] !== '') {
            $specs['mppt_count'] = (int) $input['mppt_count'];
        }
        if (isset($input['strings_per_inverter']) && $input['strings_per_inverter'] !== '') {
            $specs['strings_per_inverter'] = (int) $input['strings_per_inverter'];
        }
        if (isset($input['max_dc_input_current_per_mppt_a']) && $input['max_dc_input_current_per_mppt_a'] !== '') {
            $specs['max_dc_input_current_per_mppt_a'] = (float) $input['max_dc_input_current_per_mppt_a'];
        }
        if (isset($input['max_output_current_a']) && $input['max_output_current_a'] !== '') {
            $specs['max_output_current_a'] = (float) $input['max_output_current_a'];
        }
        if (isset($input['max_input_voltage_v']) && $input['max_input_voltage_v'] !== '') {
            $specs['max_input_voltage_v'] = (float) $input['max_input_voltage_v'];
        }
        if (isset($input['rated_input_voltage_v']) && $input['rated_input_voltage_v'] !== '') {
            $specs['rated_input_voltage_v'] = (float) $input['rated_input_voltage_v'];
        }
        if (! empty($input['mppt_voltage_range'])) {
            $specs['mppt_voltage_range'] = trim((string) $input['mppt_voltage_range']);
        }
        if (isset($input['output_voltage_v']) && $input['output_voltage_v'] !== '') {
            $specs['output_voltage_v'] = (float) $input['output_voltage_v'];
        }
        if (! empty($input['ip_rating'])) {
            $specs['ip_rating'] = trim((string) $input['ip_rating']);
        }
        if (! empty($input['communication'])) {
            $specs['communication'] = trim((string) $input['communication']);
        }

        if (self::showsBatteryFields($inverterType)) {
            if (isset($input['battery_input_voltage_v']) && $input['battery_input_voltage_v'] !== '') {
                $specs['battery_input_voltage_v'] = (float) $input['battery_input_voltage_v'];
            }
            if (isset($input['backup_power_capacity_kw']) && $input['backup_power_capacity_kw'] !== '') {
                $specs['backup_power_capacity_kw'] = (float) $input['backup_power_capacity_kw'];
            }
        }

        return $specs;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isInverterLine(?array $specifications): bool
    {
        if (! is_array($specifications)) {
            return false;
        }

        if (($specifications['_solar_category'] ?? null) === 'inverter') {
            return true;
        }

        if (! empty($specifications['inverter_type'])) {
            return true;
        }

        foreach (['brand', 'model', 'capacity_kw', 'mppt_count', 'ip_rating'] as $key) {
            if (! empty($specifications[$key])) {
                return true;
            }
        }

        return false;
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
            'inverter_type' => 'Type',
            'hybrid_voltage_level' => 'Hybrid Voltage Type',
            'brand' => 'Brand',
            'model' => 'Model',
            'origin' => 'Origin',
            'capacity_kw' => 'Capacity',
            'mppt_count' => 'Number of MPPTs',
            'strings_per_inverter' => 'Total Number of Strings',
            'mppt_voltage_range' => 'MPPT Voltage Range',
            'rated_input_voltage_v' => 'Rated Input Voltage',
            'ip_rating' => 'IP Rating',
        ];

        $entries = [];

        foreach ($map as $key => $label) {
            if (! isset($specifications[$key]) || $specifications[$key] === '' || $specifications[$key] === null) {
                continue;
            }

            $value = match ($key) {
                'capacity_kw' => self::formatNumber($specifications[$key]) . ' kW',
                'mppt_count', 'strings_per_inverter' => (string) (int) $specifications[$key],
                'rated_input_voltage_v' => self::formatNumber($specifications[$key]) . ' V',
                'mppt_voltage_range' => self::formatMpptRange($specifications[$key]),
                'hybrid_voltage_level' => self::formatHybridVoltageLabel($specifications[$key]),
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

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function pdfDescriptionLine(?array $specifications): ?string
    {
        return null;
    }

    /**
     * Merge legacy inverter specification keys for read-only display.
     *
     * @param  array<string, mixed>  $specifications
     * @return array<string, mixed>
     */
    public static function mergeLegacySpecs(array $specifications): array
    {
        if (! isset($specifications['mppt_count']) && isset($specifications['mppt_trackers'])) {
            $specifications['mppt_count'] = $specifications['mppt_trackers'];
        }

        if (! isset($specifications['max_input_voltage_v']) && isset($specifications['max_dc_input'])) {
            $specifications['max_input_voltage_v'] = $specifications['max_dc_input'];
        }

        return $specifications;
    }

    protected static function formatMpptRange(mixed $value): string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return '';
        }

        return str_ends_with(strtolower($text), 'v') ? $text : $text . ' V';
    }

    protected static function formatNumber(mixed $value): string
    {
        $number = (float) $value;

        return fmod($number, 1.0) === 0.0 ? (string) (int) $number : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    protected static function formatHybridVoltageLabel(mixed $value): string
    {
        return match ((string) $value) {
            'hybrid-low-voltage' => 'Low Voltage',
            'hybrid-high-voltage' => 'High Voltage',
            default => (string) $value,
        };
    }
}
