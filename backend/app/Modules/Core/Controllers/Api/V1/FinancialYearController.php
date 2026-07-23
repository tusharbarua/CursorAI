<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\FinancialYearService;
use App\Modules\Core\Models\FinancialYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class FinancialYearController extends ApiController
{
    public function __construct(
        protected FinancialYearService $years
    ) {}

    public function index(Request $request): JsonResponse
    {
        $years = FinancialYear::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['fiscalPeriods', 'closedByUser:id,name'])
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('financial_years', 'created_by'),
                fn ($q) => $q->with('createdByUser:id,name')
            )
            ->withCount('fiscalPeriods')
            ->orderByDesc('start_date')
            ->get()
            ->map(function (FinancialYear $year) {
                $journalCount = JournalEntry::query()
                    ->where('organization_id', $year->organization_id)
                    ->where('financial_year_id', $year->id)
                    ->count();

                $periods = $year->fiscalPeriods->map(function (FiscalPeriod $period) use ($year) {
                    $postedJournals = JournalEntry::query()
                        ->where('organization_id', $year->organization_id)
                        ->where('financial_year_id', $year->id)
                        ->whereDate('entry_date', '>=', $period->start_date)
                        ->whereDate('entry_date', '<=', $period->end_date)
                        ->where('status', 'posted')
                        ->count();

                    return [
                        'id' => $period->id,
                        'name' => $period->name,
                        'period_number' => $period->period_number,
                        'start_date' => $period->start_date?->toDateString(),
                        'end_date' => $period->end_date?->toDateString(),
                        'is_closed' => (bool) $period->is_closed,
                        'status' => $period->is_closed ? 'closed' : 'open',
                        'posted_journals' => $postedJournals,
                        'closed_at' => $period->closed_at?->toIso8601String(),
                        'closed_by' => $period->closed_by,
                    ];
                })->values();

                return [
                    'id' => $year->id,
                    'name' => $year->name,
                    'code' => $year->code,
                    'start_date' => $year->start_date?->toDateString(),
                    'end_date' => $year->end_date?->toDateString(),
                    'is_active' => (bool) $year->is_active,
                    'is_closed' => (bool) $year->is_closed,
                    'status' => $year->is_closed ? 'closed' : ($year->is_active ? 'active' : 'inactive'),
                    'periods_count' => (int) ($year->fiscal_periods_count ?? $periods->count()),
                    'journal_count' => $journalCount,
                    'created_by' => $year->created_by ?? null,
                    'created_by_name' => $year->relationLoaded('createdByUser')
                        ? ($year->createdByUser?->name)
                        : null,
                    'closed_by' => $year->closed_by,
                    'closed_by_name' => $year->closedByUser?->name,
                    'closed_at' => $year->closed_at?->toIso8601String(),
                    'periods' => $periods,
                ];
            });

        return $this->success($years);
    }

    public function show(Request $request, FinancialYear $financialYear): JsonResponse
    {
        $this->authorizeOrg($request, $financialYear);
        $payload = $this->index($request)->getData(true);

        $match = collect($payload['data'] ?? [])->firstWhere('id', $financialYear->id);

        return $this->success($match ?: $financialYear->load('fiscalPeriods'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'nullable|string|max:20',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'is_active' => 'boolean',
        ]);

        try {
            $year = $this->years->create(
                (int) $request->user()->organization_id,
                $validated,
                (int) $request->user()->id
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($year, 'Financial year created', 201);
    }

    public function activate(Request $request, FinancialYear $financialYear): JsonResponse
    {
        $this->authorizeOrg($request, $financialYear);

        try {
            $year = $this->years->activate($financialYear, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($year, 'Financial year activated');
    }

    public function deactivate(Request $request, FinancialYear $financialYear): JsonResponse
    {
        $this->authorizeOrg($request, $financialYear);

        try {
            $year = $this->years->deactivate($financialYear, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($year, 'Financial year deactivated');
    }

    public function close(Request $request, FinancialYear $financialYear): JsonResponse
    {
        $this->authorizeOrg($request, $financialYear);

        try {
            $year = $this->years->close($financialYear, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($year, 'Financial year closed');
    }

    public function generatePeriods(Request $request, FinancialYear $financialYear): JsonResponse
    {
        $this->authorizeOrg($request, $financialYear);

        try {
            $periods = $this->years->generatePeriods($financialYear);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'financial_year_id' => $financialYear->id,
            'periods' => $periods,
            'count' => count($periods),
        ], 'Accounting periods ensured');
    }

    public function closePeriod(Request $request, FiscalPeriod $fiscalPeriod): JsonResponse
    {
        if ((int) $fiscalPeriod->organization_id !== (int) $request->user()->organization_id) {
            return $this->error('Fiscal period not found', 404);
        }

        try {
            $period = $this->years->closePeriod($fiscalPeriod, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($period, 'Fiscal period closed');
    }

    public function reopenPeriod(Request $request, FiscalPeriod $fiscalPeriod): JsonResponse
    {
        if ((int) $fiscalPeriod->organization_id !== (int) $request->user()->organization_id) {
            return $this->error('Fiscal period not found', 404);
        }

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        try {
            $period = $this->years->reopenPeriod(
                $fiscalPeriod,
                (int) $request->user()->id,
                $validated['reason']
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($period, 'Fiscal period reopened');
    }

    protected function authorizeOrg(Request $request, FinancialYear $financialYear): void
    {
        if ((int) $financialYear->organization_id !== (int) $request->user()->organization_id) {
            abort(404);
        }
    }
}
