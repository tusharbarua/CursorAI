<?php

namespace App\Support;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;

class SolarPanelProductSpecs
{
    /** @var list<string> */
    public const SPEC_KEYS = [
        'brand',
        'model',
        'origin',
        'voc_v',
        'isc_a',
        'vmp_v',
        'imp_a',
        'dimension',
        'weight_kg',
        'number_of_cells',
        'efficiency_percent',
    ];

    /** @var list<string> */
    public const INPUT_KEYS = self::SPEC_KEYS;

    /** @var list<string> */
    public const SUMMARY_KEYS = [
        'brand',
        'model',
        'voc_v',
        'isc_a',
        'efficiency_percent',
    ];

    public static function isPanelCategory(?ProductCategory $category): bool
    {
        if (! $category) {
            return false;
        }

        return $category->code === 'PNL'
            || $category->slug === 'solar-module'
            || $category->solar_category === 'panel';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $specs = [];

        if (! empty($input['brand'])) {
            $specs['brand'] = trim((string) $input['brand']);
        }
        if (! empty($input['model'])) {
            $specs['model'] = trim((string) $input['model']);
        }
        if (! empty($input['origin'])) {
            $specs['origin'] = trim((string) $input['origin']);
        }
        if (isset($input['voc_v']) && $input['voc_v'] !== '') {
            $specs['voc_v'] = (float) $input['voc_v'];
        }
        if (isset($input['isc_a']) && $input['isc_a'] !== '') {
            $specs['isc_a'] = (float) $input['isc_a'];
        }
        if (isset($input['vmp_v']) && $input['vmp_v'] !== '') {
            $specs['vmp_v'] = (float) $input['vmp_v'];
        }
        if (isset($input['imp_a']) && $input['imp_a'] !== '') {
            $specs['imp_a'] = (float) $input['imp_a'];
        }
        if (! empty($input['dimension'])) {
            $specs['dimension'] = trim((string) $input['dimension']);
        }
        if (isset($input['weight_kg']) && $input['weight_kg'] !== '') {
            $specs['weight_kg'] = (float) $input['weight_kg'];
        }
        if (isset($input['number_of_cells']) && $input['number_of_cells'] !== '') {
            $specs['number_of_cells'] = (int) $input['number_of_cells'];
        }
        if (isset($input['efficiency_percent']) && $input['efficiency_percent'] !== '') {
            $specs['efficiency_percent'] = (float) $input['efficiency_percent'];
        }

        return $specs;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isPanelLine(?array $specifications): bool
    {
        return self::isPanelPdfLine($specifications, null);
    }

    /**
     * Detect solar panel lines for quotation PDF output only.
     *
     * @param  array<string, mixed>|null  $specifications
     */
    public static function isPanelPdfLine(?array $specifications, ?Product $product = null): bool
    {
        if ($product && self::isPanelCategory($product->category)) {
            return true;
        }

        if (! is_array($specifications)) {
            return false;
        }

        if (($specifications['_solar_category'] ?? null) === 'panel') {
            return true;
        }

        return isset($specifications['_panel_wattage']) && $specifications['_panel_wattage'] !== '';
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

        if ($product->brand && empty($specs['brand'])) {
            $specs['brand'] = $product->brand;
        }

        if ($product->model && empty($specs['model'])) {
            $specs['model'] = $product->model;
        }

        if ($product->wattage !== null && $product->wattage !== '') {
            $specs['_panel_wattage'] = (float) $product->wattage;
        }

        if ($product->description && empty($specs['description'])) {
            $specs['description'] = $product->description;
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

        if (self::isPanelCategory($product->category)) {
            $specs['_solar_category'] = 'panel';
        }

        return $specs;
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
            'brand' => 'Brand',
            'model' => 'Model',
            'origin' => 'Origin',
            'wattage' => 'Watt',
            'voc_v' => 'Voc',
            'isc_a' => 'Isc',
            'efficiency_percent' => 'Efficiency',
            'dimension' => 'Dimension',
            'weight_kg' => 'Weight',
        ];

        $entries = [];

        foreach ($map as $key => $label) {
            if ($key === 'wattage') {
                $wattage = self::resolveWattage($specifications);
                if ($wattage === null) {
                    continue;
                }
                $entries[] = ['key' => $key, 'label' => $label, 'value' => self::formatNumber($wattage) . ' W'];
                continue;
            }

            if (! isset($specifications[$key]) || $specifications[$key] === '' || $specifications[$key] === null) {
                continue;
            }

            $value = match ($key) {
                'voc_v', 'vmp_v' => self::formatNumber($specifications[$key]) . ' V',
                'isc_a', 'imp_a' => self::formatNumber($specifications[$key]) . ' A',
                'weight_kg' => self::formatNumber($specifications[$key]) . ' kg',
                'number_of_cells' => (string) (int) $specifications[$key],
                'efficiency_percent' => self::formatNumber($specifications[$key]) . ' %',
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
     * @param  array<string, mixed>  $specifications
     * @return array<string, mixed>
     */
    public static function mergeLegacySpecs(array $specifications): array
    {
        if (! isset($specifications['dimension']) && ! empty($specifications['dimensions'])) {
            $specifications['dimension'] = $specifications['dimensions'];
        }

        foreach ([
            'voc' => 'voc_v',
            'isc' => 'isc_a',
            'vmp' => 'vmp_v',
            'imp' => 'imp_a',
        ] as $legacy => $modern) {
            if (isset($specifications[$modern]) || empty($specifications[$legacy])) {
                continue;
            }

            $specifications[$modern] = self::parseNumericValue($specifications[$legacy]);
        }

        if (! isset($specifications['efficiency_percent']) && ! empty($specifications['efficiency'])) {
            $specifications['efficiency_percent'] = self::parseNumericValue($specifications['efficiency']);
        }

        if (! isset($specifications['brand']) && ! empty($specifications['manufacturer'])) {
            $specifications['brand'] = $specifications['manufacturer'];
        }

        return $specifications;
    }

    /**
     * @param  array<string, mixed>  $specifications
     */
    protected static function resolveWattage(array $specifications): ?float
    {
        if (isset($specifications['_panel_wattage']) && $specifications['_panel_wattage'] !== '') {
            return (float) $specifications['_panel_wattage'];
        }

        if (isset($specifications['wattage']) && $specifications['wattage'] !== '') {
            return self::parseNumericValue($specifications['wattage']);
        }

        return null;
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
