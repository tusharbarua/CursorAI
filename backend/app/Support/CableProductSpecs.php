<?php

namespace App\Support;

class CableProductSpecs
{
    /** @var list<string> */
    public const CROSS_SECTIONS = ['4', '6', '10', '16', '25', '35', '50', '70', '95', '120', '150', '185', '240', '300'];

    /** @var list<string> */
    public const CABLE_TYPES = ['DC-H1Z2Z2', 'NYY', 'BYA', 'BYM', 'BYA-Green', 'BAT Cable'];

    /** @var list<string> */
    public const CABLE_CATEGORIES = ['DC', 'AC'];

    /** @var list<string> */
    public const SPEC_KEYS = [
        'cable_category',
        'voltage_v',
        'cross_section_mm2',
        'ampere_rating_a',
        'cable_type',
        'manufacturer',
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $specs = [];

        if (! empty($input['cable_category'])) {
            $specs['cable_category'] = strtoupper((string) $input['cable_category']);
        }
        if (isset($input['voltage_v']) && $input['voltage_v'] !== '') {
            $specs['voltage_v'] = (float) $input['voltage_v'];
        }
        if (! empty($input['cross_section_mm2'])) {
            $specs['cross_section_mm2'] = (string) $input['cross_section_mm2'];
        }
        if (isset($input['ampere_rating_a']) && $input['ampere_rating_a'] !== '') {
            $specs['ampere_rating_a'] = (float) $input['ampere_rating_a'];
        }
        if (! empty($input['cable_type'])) {
            $specs['cable_type'] = (string) $input['cable_type'];
        }
        if (! empty($input['manufacturer'])) {
            $specs['manufacturer'] = trim((string) $input['manufacturer']);
        }

        return $specs;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isCableSpecifications(?array $specifications): bool
    {
        if (! is_array($specifications)) {
            return false;
        }

        foreach (self::SPEC_KEYS as $key) {
            if (! empty($specifications[$key])) {
                return true;
            }
        }

        return false;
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

        if (! empty($specifications['cable_category'])) {
            $parts[] = 'Category: ' . $specifications['cable_category'];
        }
        if (! empty($specifications['voltage_v'])) {
            $parts[] = 'Voltage: ' . self::formatNumber($specifications['voltage_v']) . 'V';
        }
        if (! empty($specifications['cross_section_mm2'])) {
            $parts[] = 'Cross Section: ' . $specifications['cross_section_mm2'] . 'mm²';
        }
        if (! empty($specifications['ampere_rating_a'])) {
            $parts[] = 'Ampere Rating: ' . self::formatNumber($specifications['ampere_rating_a']) . 'A';
        }
        if (! empty($specifications['cable_type'])) {
            $parts[] = 'Cable Type: ' . $specifications['cable_type'];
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

        $entries = [];
        $map = [
            'cable_category' => 'Cable Category',
            'voltage_v' => 'Voltage',
            'cross_section_mm2' => 'Cross Section',
            'ampere_rating_a' => 'Ampere Rating (@30°C)',
            'cable_type' => 'Cable Type',
            'manufacturer' => 'Manufacturer',
        ];

        foreach ($map as $key => $label) {
            if (empty($specifications[$key])) {
                continue;
            }

            $value = match ($key) {
                'voltage_v' => self::formatNumber($specifications[$key]) . ' V',
                'cross_section_mm2' => $specifications[$key] . ' mm²',
                'ampere_rating_a' => self::formatNumber($specifications[$key]) . ' A',
                default => (string) $specifications[$key],
            };

            $entries[] = ['key' => $key, 'label' => $label, 'value' => $value];
        }

        return $entries;
    }

    public static function suggestedName(array $specs): string
    {
        $category = strtoupper((string) ($specs['cable_category'] ?? 'DC'));
        $section = $specs['cross_section_mm2'] ?? '';

        if ($section === '') {
            return $category . ' Cable';
        }

        return sprintf('%s Cable 1x%smm²', $category, $section);
    }

    protected static function formatNumber(mixed $value): string
    {
        $number = (float) $value;

        return fmod($number, 1.0) === 0.0 ? (string) (int) $number : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }
}
