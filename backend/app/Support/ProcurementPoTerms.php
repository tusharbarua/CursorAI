<?php

namespace App\Support;

class ProcurementPoTerms
{
    public const DEFAULT_GENERAL_TERMS = <<<'TEXT'
1. Delivery – As soon as possible or Upon Alektra Renewable's Material Delivery Request.

2. All supplied items shall be 100% genuine products. Supplier shall ensure that each item is fully traceable and verifiable through the official online verification server, including valid serial numbers and factory records (if any).

3. Any items found to be non-genuine, counterfeit, defective, refurbished, tampered with, or not verifiable through the official verification server shall be immediately rejected by Alektra Renewable, in whole or in part, at the time of delivery or at any stage thereafter. In the event of rejection, Supplier shall, at its own cost and risk, arrange full replacement with 100% genuine and verifiable items within 48 (forty-eight) hours, without any impact on the agreed delivery schedule.
TEXT;

    public static function resolveGeneralTerms(?string $poOverride, ?string $settingsDefault): string
    {
        $override = trim((string) $poOverride);
        if ($override !== '') {
            return self::normalizeForPdf($override);
        }

        $fromSettings = trim((string) $settingsDefault);
        if ($fromSettings !== '') {
            return self::normalizeForPdf($fromSettings);
        }

        return self::normalizeForPdf(self::DEFAULT_GENERAL_TERMS);
    }

    /**
     * Normalize terms text for PDF: strip blank lines and excess whitespace.
     */
    public static function normalizeForPdf(string $text): string
    {
        $normalized = preg_replace("/\r\n|\r/", "\n", $text) ?? $text;
        $normalized = preg_replace('/[ \t]+/u', ' ', $normalized) ?? $normalized;

        $lines = explode("\n", $normalized);
        $cleaned = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $cleaned[] = $trimmed;
        }

        return implode("\n", $cleaned);
    }
}
