<?php

namespace App\Support;

use App\Modules\Inventory\Models\Product;

class PerWattProductPricing
{
    public const PRICING_METHOD_FIXED = ProductPricingMethod::FIXED;

    public const PRICING_METHOD_PER_WATT = ProductPricingMethod::PER_WATT;

    public static function usesPerWattPricing(?Product $product): bool
    {
        return ($product?->pricing_method ?? self::PRICING_METHOD_FIXED) === self::PRICING_METHOD_PER_WATT;
    }

    /**
     * @param  array<string, mixed>|null  $specifications
     */
    public static function usesSimplePerWattFromLine(?array $specifications): bool
    {
        if (! is_array($specifications)) {
            return false;
        }

        if (($specifications['pricing_method'] ?? null) !== self::PRICING_METHOD_PER_WATT) {
            return false;
        }

        return ! PerWattTierPricing::usesPerWattTieredPricing($specifications);
    }
}
