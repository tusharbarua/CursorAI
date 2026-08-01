<?php

namespace App\Modules\Reporting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use App\Modules\Reporting\Requests\RejectDailyConveyanceReportRequest;
use App\Modules\Reporting\Requests\StoreDailyConveyanceEntriesRequest;
use App\Modules\Reporting\Requests\SubmitDailyConveyanceReportRequest;
use App\Modules\Reporting\Requests\UpdateDailyConveyanceEntryRequest;
use App\Modules\Reporting\Requests\UpsertDailyConveyanceDaySummaryRequest;
use App\Modules\Reporting\Services\DailyConveyancePdfService;
use App\Modules\Reporting\Services\DailyConveyanceService;
use App\Support\DailyConveyanceAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DailyConveyanceController extends ApiController
{
    public function __construct(
        protected DailyConveyanceService $conveyance,
        protected DailyConveyancePdfService $pdf
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $this->assertFeature($request);
        [$userId, $year, $month] = $this->resolvePeriod($request);

        try {
            return $this->success($this->conveyance->dashboard($request->user(), $userId, $year, $month));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function entries(Request $request): JsonResponse
    {
        $this->assertFeature($request);
        [$userId, $year, $month] = $this->resolvePeriod($request);

        try {
            return $this->success($this->conveyance->groupedEntries($request->user(), $userId, $year, $month));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function employeeSummaries(Request $request): JsonResponse
    {
        $this->assertFeature($request);
        $year = (int) ($request->integer('year') ?: now()->year);
        $month = (int) ($request->integer('month') ?: now()->month);

        try {
            return $this->success($this->conveyance->employeeMonthlySummaries(
                $request->user(),
                $year,
                $month,
                $request->filled('user_id') ? (int) $request->integer('user_id') : null,
                $request->string('status')->toString() ?: null,
                $request->string('due_filter')->toString() ?: null,
                $request->string('search')->toString() ?: null,
            ));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function employees(Request $request): JsonResponse
    {
        $this->assertFeature($request);

        return $this->success(
            $this->conveyance->eligibleEmployees($request->user(), $request->string('search')->toString() ?: null)
        );
    }

    public function storeEntries(StoreDailyConveyanceEntriesRequest $request): JsonResponse
    {
        $targetUserId = (int) ($request->validated('user_id') ?: $request->user()->id);

        try {
            $created = $this->conveyance->createEntries(
                $request->user(),
                $targetUserId,
                $request->validated('entries'),
                $request->validated('day_summaries') ?? [],
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->created([
            'entries' => $created->map(fn ($e) => [
                'id' => $e->id,
                'conveyance_date' => $e->conveyance_date?->format('Y-m-d'),
                'amount' => (float) $e->amount,
            ])->values(),
            'count' => $created->count(),
        ], 'Conveyance entries saved');
    }

    public function updateEntry(UpdateDailyConveyanceEntryRequest $request, DailyConveyanceEntry $entry): JsonResponse
    {
        $validated = $request->validated();
        $daySummary = $validated['day_summary'] ?? null;
        unset($validated['day_summary']);

        try {
            $updated = $this->conveyance->updateEntry(
                $request->user(),
                $entry,
                $validated,
                is_array($daySummary) ? $daySummary : null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $updated->id,
            'conveyance_date' => $updated->conveyance_date?->format('Y-m-d'),
            'amount' => (float) $updated->amount,
        ], 'Entry updated');
    }

    public function upsertDaySummary(UpsertDailyConveyanceDaySummaryRequest $request): JsonResponse
    {
        $targetUserId = (int) ($request->validated('user_id') ?: $request->user()->id);

        try {
            $summary = $this->conveyance->upsertDaySummary(
                $request->user(),
                $targetUserId,
                $request->validated(),
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $summary->id,
            'conveyance_date' => $summary->conveyance_date?->format('Y-m-d'),
            'food_cost' => (float) $summary->food_cost,
            'miscellaneous_cost' => (float) $summary->miscellaneous_cost,
            'advance_received' => (float) $summary->advance_received,
        ], 'Day summary saved');
    }

    public function destroyEntry(Request $request, DailyConveyanceEntry $entry): JsonResponse
    {
        $this->assertFeature($request);

        try {
            $this->conveyance->deleteEntry($request->user(), $entry);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(null, 'Entry deleted');
    }

    public function submit(SubmitDailyConveyanceReportRequest $request): JsonResponse
    {
        $year = (int) $request->validated('year');
        $month = (int) $request->validated('month');

        try {
            $report = $this->conveyance->submit($request->user(), $year, $month);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $report->id,
            'status' => $report->status,
            'submitted_at' => $report->submitted_at?->toIso8601String(),
        ], 'Monthly report submitted');
    }

    public function approve(Request $request, DailyConveyanceMonthlyReport $report): JsonResponse
    {
        $this->assertFeature($request);

        try {
            $report = $this->conveyance->approve($request->user(), $report);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $report->id,
            'status' => $report->status,
            'approved_at' => $report->approved_at?->toIso8601String(),
        ], 'Monthly report approved');
    }

    public function reject(RejectDailyConveyanceReportRequest $request, DailyConveyanceMonthlyReport $report): JsonResponse
    {
        try {
            $report = $this->conveyance->reject(
                $request->user(),
                $report,
                $request->validated('reason')
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $report->id,
            'status' => $report->status,
            'rejection_reason' => $report->rejection_reason,
        ], 'Monthly report rejected');
    }

    public function lock(Request $request, DailyConveyanceMonthlyReport $report): JsonResponse
    {
        $this->assertFeature($request);

        try {
            $report = $this->conveyance->lock($request->user(), $report);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $report->id,
            'status' => $report->status,
        ], 'Monthly report locked');
    }

    public function unlock(Request $request, DailyConveyanceMonthlyReport $report): JsonResponse
    {
        $this->assertFeature($request);

        try {
            $report = $this->conveyance->unlock($request->user(), $report);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'id' => $report->id,
            'status' => $report->status,
        ], 'Monthly report unlocked');
    }

    public function pdf(Request $request): Response|JsonResponse
    {
        $this->assertFeature($request);
        [$userId, $year, $month] = $this->resolvePeriod($request);

        try {
            return $this->pdf->download($request->user(), $userId, $year, $month);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (Throwable $e) {
            report($e);

            return $this->error('Failed to generate conveyance PDF.', 500);
        }
    }

    protected function assertFeature(Request $request): void
    {
        if (! DailyConveyanceAuthorization::canAccessFeature($request->user())) {
            abort(403, 'You are not allowed to access Daily Conveyance Report.');
        }
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function resolvePeriod(Request $request): array
    {
        $userId = (int) ($request->integer('user_id') ?: $request->user()->id);
        $year = (int) ($request->integer('year') ?: now()->year);
        $month = (int) ($request->integer('month') ?: now()->month);

        if (! DailyConveyanceAuthorization::isPeriodAllowed($year, $month)) {
            abort(422, 'Conveyance reports cannot start before January 2026.');
        }

        return [$userId, $year, $month];
    }
}
