<?php

namespace App\Modules\Sales\Services;

class QuotationCalculationService
{
    /**
     * Calculate line amounts for VAT exclusive or inclusive pricing.
     *
     * @return array{net_amount: float, vat_amount: float, line_total: float}
     */
    public function calculateLine(
        float $quantity,
        float $unitPrice,
        float $discountAmount = 0,
        float $vatRate = 15.0,
        bool $vatInclusive = false
    ): array {
        $gross = round($quantity * $unitPrice, 4);
        $netBeforeVat = max(0, round($gross - $discountAmount, 4));

        if ($vatInclusive) {
            $lineTotal = $netBeforeVat;
            $netAmount = round($lineTotal / (1 + ($vatRate / 100)), 4);
            $vatAmount = round($lineTotal - $netAmount, 4);
        } else {
            $netAmount = $netBeforeVat;
            $vatAmount = round($netAmount * ($vatRate / 100), 4);
            $lineTotal = round($netAmount + $vatAmount, 4);
        }

        return [
            'net_amount' => $netAmount,
            'vat_amount' => $vatAmount,
            'line_total' => $lineTotal,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float, lines: array<int, array<string, mixed>>}
     */
    public function calculateQuotationTotals(
        array $lines,
        float $quotationDiscount = 0,
        bool $vatInclusive = false,
        ?float $defaultVatRate = null,
        bool $vatEnabled = true
    ): array {
        $subtotal = 0;
        $vatTotal = 0;
        $grandTotal = 0;
        $calculatedLines = [];

        foreach ($lines as $index => $line) {
            if ($line['is_optional'] ?? false) {
                continue;
            }

            $quantity = (float) ($line['quantity'] ?? 1);
            $unitPrice = (float) ($line['unit_price'] ?? 0);
            $discount = (float) ($line['discount_amount'] ?? 0);
            $vatRate = $vatEnabled
                ? (float) ($line['vat_rate'] ?? $defaultVatRate ?? 15)
                : 0.0;
            $lineVatInclusive = (bool) ($line['vat_inclusive'] ?? $vatInclusive);

            $amounts = $this->calculateLine($quantity, $unitPrice, $discount, $vatRate, $lineVatInclusive);

            $calculatedLines[$index] = array_merge($line, [
                'vat_amount' => $amounts['vat_amount'],
                'line_total' => $amounts['line_total'],
                'net_amount' => $amounts['net_amount'],
            ]);

            $subtotal += $amounts['net_amount'];
            $vatTotal += $amounts['vat_amount'];
            $grandTotal += $amounts['line_total'];
        }

        $quotationDiscount = max(0, round($quotationDiscount, 4));

        if ($quotationDiscount > 0) {
            if ($vatInclusive) {
                $grandTotal = max(0, round($grandTotal - $quotationDiscount, 4));
                $ratio = $grandTotal > 0 ? ($subtotal / ($subtotal + $vatTotal)) : 0;
                $subtotal = round($grandTotal * $ratio, 4);
                $vatTotal = round($grandTotal - $subtotal, 4);
            } else {
                $discountRatio = $subtotal > 0 ? min(1, $quotationDiscount / $subtotal) : 0;
                $subtotal = round($subtotal - $quotationDiscount, 4);
                $vatTotal = round($vatTotal * (1 - $discountRatio), 4);
                $grandTotal = round($subtotal + $vatTotal, 4);
            }
        }

        return [
            'subtotal' => round($subtotal, 4),
            'vat_amount' => round($vatTotal, 4),
            'total_amount' => round($grandTotal, 4),
            'lines' => $calculatedLines,
        ];
    }

    public function applyDiscount(float $amount, float $discountAmount, string $type = 'fixed'): float
    {
        if ($type === 'percent') {
            return max(0, round($amount - ($amount * ($discountAmount / 100)), 4));
        }

        return max(0, round($amount - $discountAmount, 4));
    }
}
