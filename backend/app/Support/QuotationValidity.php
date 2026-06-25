<?php

namespace App\Support;

class QuotationValidity
{
    public const DEFAULT_DAYS = 30;

    public static function resolveDefault(?int $configuredDays = null): int
    {
        if ($configuredDays !== null && $configuredDays > 0 && $configuredDays <= 365) {
            return $configuredDays;
        }

        return self::DEFAULT_DAYS;
    }

    public static function normalize(?int $days): int
    {
        return max(1, min(365, (int) ($days ?? self::DEFAULT_DAYS)));
    }
}
