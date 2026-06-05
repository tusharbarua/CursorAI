<?php

namespace App\Support;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;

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

        foreach (['cable_category', 'cross_section_mm2', 'cable_type', 'conductor_size', 'ampere_rating_a'] as $key) {
            if (! empty($specifications[$key])) {
                return true;
            }
        }

        return false;
    }

    public static function isCableCategory(?ProductCategory $category): bool
    {
        return PerMeterProductPricing::isCableCategory($category);
    }

    /**
     * Detect DC/AC cable lines for quotation PDF output.
     *
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isCablePdfLine(?array $specifications, ?Product $product = null): bool
    {
        if ($product && BatteryProductSpecs::isBatteryCategory($product->category)) {
            return false;
        }

        if (is_array($specifications) && ($specifications['_solar_category'] ?? null) === 'battery') {
            return false;
        }

        if ($product && self::isCableCategory($product->category)) {
            return true;
        }

        if (PerMeterProductPricing::usesPerMeterFromLine($specifications)) {
            return true;
        }

        return self::isCableSpecifications($specifications);
    }

    /**
     * @param  array<string, mixed>  $specifications
     * @return array<string, mixed>
     */
    public static function mergeLegacySpecs(array $specifications): array
    {
        if (empty($specifications['cross_section_mm2']) && ! empty($specifications['conductor_size'])) {
            $specifications['cross_section_mm2'] = preg_replace('/[^0-9.]/', '', (string) $specifications['conductor_size']);
        }

        if (empty($specifications['manufacturer']) && ! empty($specifications['brand'])) {
            $specifications['manufacturer'] = $specifications['brand'];
        }

        if (empty($specifications['voltage_v']) && isset($specifications['voltage']) && $specifications['voltage'] !== '') {
            $specifications['voltage_v'] = self::parseNumericValue($specifications['voltage']);
        }

        return $specifications;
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

        if ($product->description && empty($specs['description'])) {
            $specs['description'] = $product->description;
        }

        if ($product->voltage !== null && $product->voltage !== '' && empty($specs['voltage_v'])) {
            $specs['voltage_v'] = (float) $product->voltage;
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

        return $specs;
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
            'cable_type' => 'Cable Type',
            'voltage_v' => 'Voltage',
            'cross_section_mm2' => 'Cross Section',
            'ampere_rating_a' => 'Ampere Rating (@30°C)',
            'manufacturer' => 'Manufacturer',
        ];

        $entries = [];

        foreach ($map as $key => $label) {
            if (! isset($specifications[$key]) || $specifications[$key] === '' || $specifications[$key] === null) {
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

        $description = trim((string) ($specifications['description'] ?? ''));
        if ($description !== '') {
            $entries[] = ['key' => 'description', 'label' => 'Description', 'value' => $description];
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
