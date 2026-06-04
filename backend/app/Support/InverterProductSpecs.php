<?php

namespace App\Support;

use App\Modules\Inventory\Models\ProductCategory;

class InverterProductSpecs
{
    /** @var list<string> */
    public const INVERTER_TYPES = ['Ongrid', 'Hybrid', 'Offgrid'];

    /** @var list<string> */
    public const SPEC_KEYS = [
        'inverter_type',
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

        return $category->code === 'INV' || $category->solar_category === 'inverter';
    }

    public static function showsBatteryFields(?string $inverterType): bool
    {
        return in_array($inverterType, ['Hybrid', 'Offgrid'], true);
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

        $inverterType = (string) ($specifications['inverter_type'] ?? '');
        $showBatteryFields = self::showsBatteryFields($inverterType);

        $map = [
            'inverter_type' => 'Type',
            'brand' => 'Brand',
            'model' => 'Model',
            'capacity_kw' => 'Capacity',
            'mppt_count' => 'Number of MPPTs',
            'strings_per_inverter' => 'Total Number of Strings',
            'max_dc_input_current_per_mppt_a' => 'Max DC Input Current per MPPT',
            'max_output_current_a' => 'Max Output Current',
            'max_input_voltage_v' => 'Max Input Voltage',
            'rated_input_voltage_v' => 'Rated Input Voltage',
            'mppt_voltage_range' => 'MPPT Voltage Range',
            'output_voltage_v' => 'Output Voltage',
            'ip_rating' => 'IP Rating',
            'communication' => 'Communication',
            'origin' => 'Origin',
            'battery_input_voltage_v' => 'Battery Input Voltage',
            'backup_power_capacity_kw' => 'Backup Power Capacity',
        ];

        $entries = [];

        foreach ($map as $key => $label) {
            if (in_array($key, self::CONDITIONAL_SPEC_KEYS, true) && ! $showBatteryFields) {
                continue;
            }

            if (! isset($specifications[$key]) || $specifications[$key] === '' || $specifications[$key] === null) {
                continue;
            }

            $value = match ($key) {
                'capacity_kw', 'backup_power_capacity_kw' => self::formatNumber($specifications[$key]) . ' kW',
                'mppt_count', 'strings_per_inverter' => (string) (int) $specifications[$key],
                'max_dc_input_current_per_mppt_a', 'max_output_current_a' => self::formatNumber($specifications[$key]) . ' A',
                'max_input_voltage_v', 'rated_input_voltage_v', 'output_voltage_v', 'battery_input_voltage_v' => self::formatNumber($specifications[$key]) . ' V',
                'mppt_voltage_range' => self::formatMpptRange($specifications[$key]),
                default => (string) $specifications[$key],
            };

            $entries[] = ['key' => $key, 'label' => $label, 'value' => $value];
        }

        return $entries;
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
}
