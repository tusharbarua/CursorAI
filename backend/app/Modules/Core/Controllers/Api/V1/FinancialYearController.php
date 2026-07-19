<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Services\AccountingPeriodService;
use App\Modules\Core\Models\FinancialYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinancialYearController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $years = FinancialYear::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with('fiscalPeriods')
            ->orderByDesc('start_date')
            ->get();

        return $this->success($years);
    }

    public function store(Request $request, AccountingPeriodService $periods): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:20',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'is_active' => 'boolean',
        ]);

        if ($request->boolean('is_active', true)) {
            FinancialYear::where('organization_id', $request->user()->organization_id)
                ->update(['is_active' => false]);
        }

        $year = FinancialYear::create([
            ...collect($validated)->except('is_active')->all(),
            'organization_id' => $request->user()->organization_id,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $periods->ensurePeriodsForFinancialYear($year);

        return $this->success($year->load('fiscalPeriods'), 'Financial year created', 201);
    }

    public function close(Request $request, FinancialYear $financialYear): JsonResponse
    {
        if ($financialYear->is_closed) {
            return $this->error('Financial year is already closed', 422);
        }

        $financialYear->update([
            'is_closed' => true,
            'is_active' => false,
            'closed_at' => now(),
            'closed_by' => $request->user()->id,
        ]);

        FiscalPeriod::where('financial_year_id', $financialYear->id)
            ->update(['is_closed' => true, 'closed_at' => now(), 'closed_by' => $request->user()->id]);

        return $this->success($financialYear->fresh(), 'Financial year closed');
    }

    public function closePeriod(Request $request, FiscalPeriod $fiscalPeriod): JsonResponse
    {
        $fiscalPeriod->update([
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => $request->user()->id,
        ]);

        return $this->success($fiscalPeriod->fresh(), 'Fiscal period closed');
    }
}
