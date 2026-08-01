<?php

namespace App\Modules\Reporting\Services;

/**
 * Single source of truth for Daily Conveyance cost/advance math.
 * No month carry-forward; each call is scoped to the values passed in.
 */
class DailyConveyanceTotals
{
    public static function money(float|int|string|null $value): float
    {
        return round((float) ($value ?? 0), 2);
    }

    /**
     * @return array{
     *     conveyance_total: float,
     *     food_cost: float,
     *     miscellaneous_cost: float,
     *     gross_cost: float,
     *     advance_received: float,
     *     net_position: float,
     *     due_to_employee: float,
     *     excess_advance: float,
     *     net_label: 'due_to_employee'|'excess_advance'|'balanced'
     * }
     */
    public static function compose(
        float|int|string|null $conveyance,
        float|int|string|null $food,
        float|int|string|null $miscellaneous,
        float|int|string|null $advance
    ): array {
        $conveyanceTotal = self::money($conveyance);
        $foodCost = self::money($food);
        $miscCost = self::money($miscellaneous);
        $advanceReceived = self::money($advance);
        $gross = self::money($conveyanceTotal + $foodCost + $miscCost);
        $net = self::money($gross - $advanceReceived);

        $label = 'balanced';
        if ($net > 0) {
            $label = 'due_to_employee';
        } elseif ($net < 0) {
            $label = 'excess_advance';
        }

        return [
            'conveyance_total' => $conveyanceTotal,
            'food_cost' => $foodCost,
            'miscellaneous_cost' => $miscCost,
            'gross_cost' => $gross,
            'advance_received' => $advanceReceived,
            'net_position' => $net,
            'due_to_employee' => $net > 0 ? $net : 0.0,
            'excess_advance' => $net < 0 ? abs($net) : 0.0,
            'net_label' => $label,
        ];
    }

    /**
     * @param  array{food_cost?: float|int|string|null, miscellaneous_cost?: float|int|string|null, advance_received?: float|int|string|null}|null  $summary
     * @return array{
     *     conveyance_total: float,
     *     food_cost: float,
     *     miscellaneous_cost: float,
     *     gross_cost: float,
     *     advance_received: float,
     *     net_position: float,
     *     due_to_employee: float,
     *     excess_advance: float,
     *     net_label: 'due_to_employee'|'excess_advance'|'balanced'
     * }
     */
    public static function forDay(float|int|string|null $conveyance, ?array $summary): array
    {
        return self::compose(
            $conveyance,
            $summary['food_cost'] ?? 0,
            $summary['miscellaneous_cost'] ?? 0,
            $summary['advance_received'] ?? 0,
        );
    }
}
