<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Core\Models\FinancialYear;
use Carbon\Carbon;

class FiscalPeriodLockService
{
    public function resolvePeriod(int $organizationId, string $entryDate): array
    {
        $date = Carbon::parse($entryDate);
        $dateLabel = $date->format('j F Y');

        $financialYear = FinancialYear::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->first();

        if (! $financialYear) {
            throw new \InvalidArgumentException(
                "No active financial year covers this entry date ({$dateLabel}). Configure or activate the applicable financial year under Accounting → Settings → Financial Years & Periods."
            );
        }

        if ($financialYear->is_closed) {
            throw new \InvalidArgumentException(
                "Financial year {$financialYear->name} is closed. Posting is not allowed for {$dateLabel}."
            );
        }

        $fiscalPeriod = FiscalPeriod::query()
            ->where('organization_id', $organizationId)
            ->where('financial_year_id', $financialYear->id)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->first();

        if (! $fiscalPeriod) {
            throw new \InvalidArgumentException(
                "No accounting period covers {$dateLabel} in financial year {$financialYear->name}. Generate monthly periods for that year."
            );
        }

        if ($fiscalPeriod->is_closed) {
            throw new \InvalidArgumentException(
                "Fiscal period {$fiscalPeriod->name} is closed. Posting is not allowed for {$dateLabel}."
            );
        }

        return [
            'financial_year_id' => $financialYear->id,
            'fiscal_period_id' => $fiscalPeriod->id,
        ];
    }
}
