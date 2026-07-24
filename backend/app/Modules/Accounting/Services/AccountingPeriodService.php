<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Core\Models\FinancialYear;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AccountingPeriodService
{
    /**
     * Ensure monthly fiscal periods exist covering the full financial year range.
     *
     * @return list<FiscalPeriod>
     */
    public function ensurePeriodsForFinancialYear(FinancialYear $year): array
    {
        return DB::transaction(function () use ($year) {
            $existing = FiscalPeriod::query()
                ->where('financial_year_id', $year->id)
                ->get()
                ->keyBy('period_number');

            $start = Carbon::parse($year->start_date)->startOfDay();
            $end = Carbon::parse($year->end_date)->endOfDay();

            $created = [];
            $cursor = $start->copy()->startOfMonth();
            $periodNumber = 1;

            while ($cursor->lte($end)) {
                $periodStart = $cursor->copy()->startOfMonth();
                if ($periodStart->lt($start)) {
                    $periodStart = $start->copy();
                }

                $periodEnd = $cursor->copy()->endOfMonth();
                if ($periodEnd->gt($end)) {
                    $periodEnd = $end->copy();
                }

                if ($existing->has($periodNumber)) {
                    $created[] = $existing->get($periodNumber);
                } else {
                    $created[] = FiscalPeriod::query()->create([
                        'organization_id' => $year->organization_id,
                        'financial_year_id' => $year->id,
                        'name' => $periodStart->format('M Y'),
                        'period_number' => $periodNumber,
                        'start_date' => $periodStart->toDateString(),
                        'end_date' => $periodEnd->toDateString(),
                        'is_closed' => false,
                    ]);
                }

                $cursor->addMonth();
                $periodNumber++;

                // Safety bound for pathological date ranges.
                if ($periodNumber > 120) {
                    break;
                }
            }

            return $created;
        });
    }
}
