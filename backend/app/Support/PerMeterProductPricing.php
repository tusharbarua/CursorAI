<?php

namespace App\Support;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;

class PerMeterProductPricing
{
    public static function usesPerMeterPricing(?Product $product): bool
    {
        return ($product?->pricing_method ?? ProductPricingMethod::FIXED) === ProductPricingMethod::PER_METER;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function usesPerMeterFromLine(?array $specifications): bool
    {
        return is_array($specifications)
            && ($specifications['pricing_method'] ?? null) === ProductPricingMethod::PER_METER;
    }

    public static function isCableCategory(?ProductCategory $category): bool
    {
        if (! $category) {
            return false;
        }

        return $category->code === 'CBL'
            || $category->slug === 'dc-ac-cable'
            || $category->solar_category === 'cable';
    }
}
