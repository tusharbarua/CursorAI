<?php

namespace App\Support;

class ProductPricingMethod
{
    public const FIXED = 'fixed_quantity';

    public const PER_WATT = 'per_watt';

    public const PER_METER = 'per_meter';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::FIXED, self::PER_WATT, self::PER_METER];
    }
}
