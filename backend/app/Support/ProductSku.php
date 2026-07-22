<?php

namespace App\Support;

/**
 * Authoritative product SKU normalization.
 *
 * - Trim whitespace
 * - Uppercase non-null values
 * - Blank / whitespace-only → null (never store blank SKUs)
 */
final class ProductSku
{
    public static function normalize(mixed $sku): ?string
    {
        if ($sku === null) {
            return null;
        }

        $normalized = strtoupper(trim((string) $sku));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Canonical comparison key for case/space-insensitive uniqueness.
     */
    public static function comparisonKey(?string $sku): ?string
    {
        $normalized = self::normalize($sku);

        return $normalized === null ? null : strtolower($normalized);
    }
}
