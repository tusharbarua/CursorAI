<?php

namespace App\Modules\Solar\Services;

/**
 * Solar ROI and payback calculator for Bangladesh net-metering projects.
 * Uses simplified assumptions; production values should be calibrated per site irradiance.
 */
class RoiCalculatorService
{
    public function calculate(array $input): array
    {
        $capacityKw = (float) ($input['capacity_kw'] ?? 0);
        $systemCost = (float) ($input['system_cost'] ?? 0);
        $tariffBdt = (float) ($input['tariff_bdt_per_kwh'] ?? 8.5);
        $annualGenerationKwh = (float) ($input['annual_generation_kwh'] ?? $capacityKw * 1200);
        $selfConsumptionPercent = (float) ($input['self_consumption_percent'] ?? 70);
        $escalationPercent = (float) ($input['tariff_escalation_percent'] ?? 3);
        $discountRate = (float) ($input['discount_rate_percent'] ?? 8);
        $years = (int) ($input['analysis_years'] ?? 25);

        $annualSavingsYear1 = $annualGenerationKwh * ($selfConsumptionPercent / 100) * $tariffBdt;
        $cumulativeSavings = 0;
        $yearlyBreakdown = [];

        for ($y = 1; $y <= $years; $y++) {
            $savings = $annualSavingsYear1 * pow(1 + ($escalationPercent / 100), $y - 1);
            $cumulativeSavings += $savings;
            $yearlyBreakdown[] = [
                'year' => $y,
                'generation_kwh' => round($annualGenerationKwh, 2),
                'savings_bdt' => round($savings, 2),
                'cumulative_savings_bdt' => round($cumulativeSavings, 2),
            ];
        }

        $paybackYears = $annualSavingsYear1 > 0
            ? round($systemCost / $annualSavingsYear1, 2)
            : null;

        $npv = $this->npv($systemCost, $yearlyBreakdown, $discountRate);
        $roiPercent = $systemCost > 0
            ? round((($cumulativeSavings - $systemCost) / $systemCost) * 100, 2)
            : 0;

        return [
            'capacity_kw' => $capacityKw,
            'system_cost_bdt' => $systemCost,
            'annual_generation_kwh' => $annualGenerationKwh,
            'annual_savings_year1_bdt' => round($annualSavingsYear1, 2),
            'payback_years' => $paybackYears,
            'roi_percent_25yr' => $roiPercent,
            'npv_bdt' => round($npv, 2),
            'yearly_breakdown' => $yearlyBreakdown,
            'assumptions' => [
                'tariff_bdt_per_kwh' => $tariffBdt,
                'self_consumption_percent' => $selfConsumptionPercent,
                'tariff_escalation_percent' => $escalationPercent,
                'discount_rate_percent' => $discountRate,
                'analysis_years' => $years,
            ],
        ];
    }

    protected function npv(float $initialCost, array $yearlyBreakdown, float $discountRate): float
    {
        $npv = -$initialCost;
        $rate = $discountRate / 100;

        foreach ($yearlyBreakdown as $row) {
            $y = $row['year'];
            $npv += $row['savings_bdt'] / pow(1 + $rate, $y);
        }

        return $npv;
    }
}
