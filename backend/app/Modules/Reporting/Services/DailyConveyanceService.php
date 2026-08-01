<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Models\User;
use App\Modules\Reporting\Models\DailyConveyanceDaySummary;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use App\Services\AuditService;
use App\Support\DailyConveyanceAuthorization;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DailyConveyanceService
{
    public function assertPeriod(int $year, int $month): void
    {
        if (! DailyConveyanceAuthorization::isPeriodAllowed($year, $month)) {
            throw new InvalidArgumentException('Conveyance reports cannot start before January 2026.');
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodBounds(int $year, int $month): array
    {
        $this->assertPeriod($year, $month);
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $endExclusive = (clone $start)->addMonth();

        return [$start, $endExclusive];
    }

    public function findOrCreateMonthlyReport(User $owner, int $year, int $month): DailyConveyanceMonthlyReport
    {
        $this->assertPeriod($year, $month);

        return DailyConveyanceMonthlyReport::query()->firstOrCreate(
            [
                'organization_id' => $owner->organization_id,
                'user_id' => $owner->id,
                'report_year' => $year,
                'report_month' => $month,
            ],
            [
                'status' => DailyConveyanceMonthlyReport::STATUS_DRAFT,
            ]
        );
    }

    public function dashboard(User $actor, int $targetUserId, int $year, int $month): array
    {
        if (! DailyConveyanceAuthorization::canAccessUserReport($actor, $targetUserId)) {
            abort(403, 'You are not allowed to view this conveyance report.');
        }

        $this->assertPeriod($year, $month);

        $owner = User::query()->findOrFail($targetUserId);
        $report = DailyConveyanceMonthlyReport::query()
            ->where('user_id', $targetUserId)
            ->where('report_year', $year)
            ->where('report_month', $month)
            ->first();

        if (! $report) {
            $report = new DailyConveyanceMonthlyReport([
                'organization_id' => $owner->organization_id,
                'user_id' => $owner->id,
                'report_year' => $year,
                'report_month' => $month,
                'status' => DailyConveyanceMonthlyReport::STATUS_DRAFT,
            ]);
        }

        $entries = $this->entriesForPeriod($targetUserId, $year, $month);
        $daySummaries = $this->daySummariesForPeriod($targetUserId, $year, $month);
        $totals = $this->monthlyTotalsFromCollections($entries, $daySummaries);
        $editableReport = $report->exists
            ? $report
            : $this->ephemeralReport($owner, $year, $month);

        return [
            'report' => [
                'id' => $report->exists ? $report->id : null,
                'status' => $report->status ?? DailyConveyanceMonthlyReport::STATUS_DRAFT,
                'rejection_reason' => $report->rejection_reason,
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'approved_at' => $report->approved_at?->toIso8601String(),
                'submitted_by' => $report->exists ? $report->submitted_by : null,
                'approved_by' => $report->exists ? $report->approved_by : null,
            ],
            'employee' => [
                'id' => $owner->id,
                'name' => $owner->name,
                'employee_code' => $owner->employee_code,
                'designation' => $owner->designation,
                'department' => $owner->department,
                'roles' => $owner->getRoleNames()->values()->all(),
            ],
            'year' => $year,
            'month' => $month,
            'month_label' => strtoupper(Carbon::create($year, $month, 1)->format('F')).', '.substr((string) $year, -2),
            'status' => $report->status ?? DailyConveyanceMonthlyReport::STATUS_DRAFT,
            'monthly_total' => $totals['conveyance_total'],
            'monthly_conveyance_total' => $totals['conveyance_total'],
            'monthly_food_total' => $totals['food_cost'],
            'monthly_miscellaneous_total' => $totals['miscellaneous_cost'],
            'monthly_gross_total' => $totals['gross_cost'],
            'monthly_advance_total' => $totals['advance_received'],
            'monthly_net_position' => $totals['net_position'],
            'monthly_due_to_employee' => $totals['due_to_employee'],
            'monthly_excess_advance' => $totals['excess_advance'],
            'monthly_net_label' => $totals['net_label'],
            'entry_count' => $entries->count(),
            'day_summary_count' => $daySummaries->count(),
            'independence_note' => 'This report is calculated independently for the selected month. No prior-month balance is carried forward.',
            'can_edit' => DailyConveyanceAuthorization::canEditReport($actor, $editableReport),
            'can_submit' => DailyConveyanceAuthorization::canSubmit($actor)
                && (int) $actor->id === $targetUserId
                && in_array($report->status ?? 'draft', ['draft', 'rejected'], true)
                && $entries->isNotEmpty(),
            'can_approve' => DailyConveyanceAuthorization::canApprove($actor)
                && ($report->status ?? null) === DailyConveyanceMonthlyReport::STATUS_SUBMITTED
                && (int) $actor->id !== $targetUserId,
            'can_reject' => DailyConveyanceAuthorization::canReject($actor)
                && ($report->status ?? null) === DailyConveyanceMonthlyReport::STATUS_SUBMITTED
                && (int) $actor->id !== $targetUserId,
            'can_lock' => DailyConveyanceAuthorization::canUnlock($actor)
                && ($report->status ?? null) === DailyConveyanceMonthlyReport::STATUS_APPROVED,
            'can_unlock' => DailyConveyanceAuthorization::canUnlock($actor)
                && in_array($report->status ?? null, [
                    DailyConveyanceMonthlyReport::STATUS_APPROVED,
                    DailyConveyanceMonthlyReport::STATUS_LOCKED,
                ], true),
            'can_download' => $entries->isNotEmpty(),
            'can_view_all' => DailyConveyanceAuthorization::canViewAll($actor),
            'rejection_reason' => $report->rejection_reason,
            'submitted_at' => $report->submitted_at?->toIso8601String(),
            'approved_at' => $report->approved_at?->toIso8601String(),
            'earliest_year' => DailyConveyanceAuthorization::EARLIEST_YEAR,
            'earliest_month' => DailyConveyanceAuthorization::EARLIEST_MONTH,
        ];
    }

    public function groupedEntries(User $actor, int $targetUserId, int $year, int $month): array
    {
        if (! DailyConveyanceAuthorization::canAccessUserReport($actor, $targetUserId)) {
            abort(403, 'You are not allowed to view this conveyance report.');
        }

        $entries = $this->entriesForPeriod($targetUserId, $year, $month);
        $daySummaries = $this->daySummariesForPeriod($targetUserId, $year, $month)
            ->keyBy(fn (DailyConveyanceDaySummary $s) => $s->conveyance_date->format('Y-m-d'));

        $groups = [];
        $serial = 1;
        $monthlyConveyance = 0.0;
        $monthlyFood = 0.0;
        $monthlyMisc = 0.0;
        $monthlyAdvance = 0.0;

        $dates = $entries->map(fn ($e) => $e->conveyance_date->format('Y-m-d'))
            ->merge($daySummaries->keys())
            ->unique()
            ->sort()
            ->values();

        foreach ($dates as $date) {
            $dayEntries = $entries->filter(fn ($e) => $e->conveyance_date->format('Y-m-d') === $date)
                ->sortBy('departure_time')
                ->values();
            $summary = $daySummaries->get($date);
            $dayConveyance = 0.0;
            $rows = [];
            foreach ($dayEntries as $entry) {
                $amount = (float) $entry->amount;
                $dayConveyance += $amount;
                $rows[] = $this->entryPayload($entry, $serial++);
            }

            $totals = DailyConveyanceTotals::compose(
                $dayConveyance,
                $summary?->food_cost,
                $summary?->miscellaneous_cost,
                $summary?->advance_received,
            );

            $monthlyConveyance += $totals['conveyance_total'];
            $monthlyFood += $totals['food_cost'];
            $monthlyMisc += $totals['miscellaneous_cost'];
            $monthlyAdvance += $totals['advance_received'];

            $groups[] = [
                'date' => $date,
                'date_label' => Carbon::parse($date)->format('d M Y'),
                'daily_total' => $totals['conveyance_total'],
                'daily_conveyance_total' => $totals['conveyance_total'],
                'daily_food_cost' => $totals['food_cost'],
                'daily_miscellaneous_cost' => $totals['miscellaneous_cost'],
                'daily_gross_cost' => $totals['gross_cost'],
                'daily_advance_received' => $totals['advance_received'],
                'daily_net_position' => $totals['net_position'],
                'daily_due_to_employee' => $totals['due_to_employee'],
                'daily_excess_advance' => $totals['excess_advance'],
                'daily_net_label' => $totals['net_label'],
                'miscellaneous_description' => $summary?->miscellaneous_description,
                'advance_reference' => $summary?->advance_reference,
                'day_remarks' => $summary?->remarks,
                'day_summary_id' => $summary?->id,
                'entries' => $rows,
            ];
        }

        $monthly = DailyConveyanceTotals::compose(
            $monthlyConveyance,
            $monthlyFood,
            $monthlyMisc,
            $monthlyAdvance,
        );

        return [
            'groups' => $groups,
            'monthly_total' => $monthly['conveyance_total'],
            'monthly_conveyance_total' => $monthly['conveyance_total'],
            'monthly_food_total' => $monthly['food_cost'],
            'monthly_miscellaneous_total' => $monthly['miscellaneous_cost'],
            'monthly_gross_total' => $monthly['gross_cost'],
            'monthly_advance_total' => $monthly['advance_received'],
            'monthly_net_position' => $monthly['net_position'],
            'monthly_due_to_employee' => $monthly['due_to_employee'],
            'monthly_excess_advance' => $monthly['excess_advance'],
            'monthly_net_label' => $monthly['net_label'],
            'entry_count' => $entries->count(),
            'independence_note' => 'This report is calculated independently for the selected month. No prior-month balance is carried forward.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $daySummaries
     */
    public function createEntries(User $actor, int $targetUserId, array $rows, array $daySummaries = []): Collection
    {
        if (! DailyConveyanceAuthorization::canAccessUserReport($actor, $targetUserId)) {
            abort(403);
        }
        if (! DailyConveyanceAuthorization::canCreate($actor)) {
            abort(403, 'You are not allowed to create conveyance entries.');
        }
        if ((int) $actor->id !== $targetUserId && ! DailyConveyanceAuthorization::canManageAll($actor)) {
            abort(403, 'You can only create entries for yourself.');
        }

        $owner = User::query()->findOrFail($targetUserId);
        $summariesByDate = $this->indexDaySummaryPayloads($daySummaries);

        return DB::transaction(function () use ($actor, $owner, $rows, $summariesByDate) {
            $created = collect();
            $touchedDates = [];

            foreach ($rows as $row) {
                $date = Carbon::parse($row['conveyance_date'])->startOfDay();
                if ($date->lt(DailyConveyanceAuthorization::earliestDate())) {
                    throw new InvalidArgumentException('Conveyance date cannot be before January 1, 2026.');
                }

                $report = $this->findOrCreateMonthlyReport($owner, (int) $date->year, (int) $date->month);
                if (! DailyConveyanceAuthorization::canEditReport($actor, $report)) {
                    throw new InvalidArgumentException('This monthly report is not editable.');
                }

                // Lock the monthly report row to serialize concurrent batch saves.
                DailyConveyanceMonthlyReport::query()->whereKey($report->id)->lockForUpdate()->first();

                $entry = DailyConveyanceEntry::query()->create([
                    'organization_id' => $owner->organization_id,
                    'monthly_report_id' => $report->id,
                    'user_id' => $owner->id,
                    'conveyance_date' => $date->toDateString(),
                    'started_from' => trim((string) $row['started_from']),
                    'departure_time' => $row['departure_time'],
                    'destination' => trim((string) $row['destination']),
                    'arrival_time' => $row['arrival_time'],
                    'transport_means' => $row['transport_means'],
                    'other_transport_means' => ($row['transport_means'] ?? '') === 'other'
                        ? trim((string) ($row['other_transport_means'] ?? ''))
                        : null,
                    'amount' => $row['amount'],
                    'remarks' => isset($row['remarks']) ? trim((string) $row['remarks']) : null,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                AuditService::logSensitiveAction(
                    event: 'daily_conveyance.entry_created',
                    module: 'reporting',
                    model: $entry,
                    newValues: $entry->only(['conveyance_date', 'amount', 'transport_means', 'destination']),
                );

                $created->push($entry);
                $touchedDates[$date->toDateString()] = true;
            }

            foreach (array_keys($touchedDates) as $dateKey) {
                if (isset($summariesByDate[$dateKey])) {
                    $this->upsertDaySummaryLocked($actor, $owner, $dateKey, $summariesByDate[$dateKey]);
                }
            }

            // Day summaries for dates not present in this trip batch are ignored —
            // day costs must attach to trip dates to avoid orphan-only summaries.

            return $created;
        });
    }

    public function updateEntry(User $actor, DailyConveyanceEntry $entry, array $data, ?array $daySummary = null): DailyConveyanceEntry
    {
        $entry->loadMissing('monthlyReport');
        $report = $entry->monthlyReport;
        if (! DailyConveyanceAuthorization::canEditReport($actor, $report)) {
            abort(403, 'This entry cannot be edited.');
        }
        if ((int) $actor->id !== (int) $entry->user_id && ! DailyConveyanceAuthorization::canManageAll($actor)) {
            abort(403);
        }

        $date = Carbon::parse($data['conveyance_date'] ?? $entry->conveyance_date)->startOfDay();
        if ($date->lt(DailyConveyanceAuthorization::earliestDate())) {
            throw new InvalidArgumentException('Conveyance date cannot be before January 1, 2026.');
        }

        if ((int) $date->year !== (int) $report->report_year || (int) $date->month !== (int) $report->report_month) {
            throw new InvalidArgumentException('Entry date must belong to the selected report month.');
        }

        return DB::transaction(function () use ($actor, $entry, $data, $date, $daySummary, $report) {
            DailyConveyanceMonthlyReport::query()->whereKey($report->id)->lockForUpdate()->first();

            $old = $entry->only(['conveyance_date', 'amount', 'started_from', 'destination', 'transport_means']);

            $entry->fill([
                'conveyance_date' => $date->toDateString(),
                'started_from' => trim((string) ($data['started_from'] ?? $entry->started_from)),
                'departure_time' => $data['departure_time'] ?? $entry->departure_time,
                'destination' => trim((string) ($data['destination'] ?? $entry->destination)),
                'arrival_time' => $data['arrival_time'] ?? $entry->arrival_time,
                'transport_means' => $data['transport_means'] ?? $entry->transport_means,
                'other_transport_means' => (($data['transport_means'] ?? $entry->transport_means) === 'other')
                    ? trim((string) ($data['other_transport_means'] ?? ''))
                    : null,
                'amount' => $data['amount'] ?? $entry->amount,
                'remarks' => array_key_exists('remarks', $data)
                    ? (trim((string) $data['remarks']) ?: null)
                    : $entry->remarks,
                'updated_by' => $actor->id,
            ])->save();

            AuditService::logSensitiveAction(
                event: 'daily_conveyance.entry_updated',
                module: 'reporting',
                model: $entry,
                oldValues: $old,
                newValues: $entry->only(['conveyance_date', 'amount', 'started_from', 'destination', 'transport_means']),
            );

            if (is_array($daySummary)) {
                $owner = User::query()->findOrFail($entry->user_id);
                $this->upsertDaySummaryLocked($actor, $owner, $date->toDateString(), $daySummary);
            }

            return $entry->fresh();
        });
    }

    public function upsertDaySummary(User $actor, int $targetUserId, array $payload): DailyConveyanceDaySummary
    {
        if (! DailyConveyanceAuthorization::canAccessUserReport($actor, $targetUserId)) {
            abort(403);
        }
        if ((int) $actor->id !== $targetUserId && ! DailyConveyanceAuthorization::canManageAll($actor)) {
            abort(403, 'You can only edit day summaries for yourself.');
        }

        $owner = User::query()->findOrFail($targetUserId);
        $date = Carbon::parse($payload['conveyance_date'])->startOfDay();
        if ($date->lt(DailyConveyanceAuthorization::earliestDate())) {
            throw new InvalidArgumentException('Conveyance date cannot be before January 1, 2026.');
        }

        $report = $this->findOrCreateMonthlyReport($owner, (int) $date->year, (int) $date->month);
        if (! DailyConveyanceAuthorization::canEditReport($actor, $report)) {
            abort(403, 'This day summary cannot be edited.');
        }

        return DB::transaction(function () use ($actor, $owner, $date, $payload, $report) {
            DailyConveyanceMonthlyReport::query()->whereKey($report->id)->lockForUpdate()->first();

            $hasTrip = DailyConveyanceEntry::query()
                ->where('organization_id', $owner->organization_id)
                ->where('user_id', $owner->id)
                ->whereDate('conveyance_date', $date->toDateString())
                ->exists();

            if (! $hasTrip) {
                throw new InvalidArgumentException(
                    'Day costs can only be saved for a date that already has at least one conveyance trip.'
                );
            }

            return $this->upsertDaySummaryLocked($actor, $owner, $date->toDateString(), $payload);
        });
    }

    public function deleteEntry(User $actor, DailyConveyanceEntry $entry): void
    {
        $entry->loadMissing('monthlyReport');
        if (! DailyConveyanceAuthorization::canDeleteEntry($actor, $entry->monthlyReport)) {
            abort(403, 'This entry cannot be deleted.');
        }
        if ((int) $actor->id !== (int) $entry->user_id && ! DailyConveyanceAuthorization::canManageAll($actor)) {
            abort(403);
        }

        $date = $entry->conveyance_date?->format('Y-m-d');
        $userId = (int) $entry->user_id;
        $orgId = (int) $entry->organization_id;

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.entry_deleted',
            module: 'reporting',
            model: $entry,
            oldValues: $entry->only(['id', 'conveyance_date', 'amount']),
        );

        DB::transaction(function () use ($entry, $date, $userId, $orgId, $actor) {
            $entry->delete();

            // Orphan policy: when the last active trip for a date is removed, soft-delete
            // the day summary so food/misc/advance do not inflate totals without trips.
            // Soft-deleted summaries are restored on the next upsert for that date.
            if ($date === null) {
                return;
            }

            $remaining = DailyConveyanceEntry::query()
                ->where('organization_id', $orgId)
                ->where('user_id', $userId)
                ->whereDate('conveyance_date', $date)
                ->count();

            if ($remaining > 0) {
                return;
            }

            $summary = DailyConveyanceDaySummary::query()
                ->where('organization_id', $orgId)
                ->where('user_id', $userId)
                ->whereDate('conveyance_date', $date)
                ->lockForUpdate()
                ->first();

            if (! $summary) {
                return;
            }

            AuditService::logSensitiveAction(
                event: 'daily_conveyance.day_summary_deleted',
                module: 'reporting',
                model: $summary,
                oldValues: $summary->only([
                    'conveyance_date',
                    'food_cost',
                    'miscellaneous_cost',
                    'advance_received',
                ]),
                newValues: ['reason' => 'last_trip_deleted', 'deleted_by' => $actor->id],
            );

            $summary->delete();
        });
    }

    public function submit(User $actor, int $year, int $month): DailyConveyanceMonthlyReport
    {
        $this->assertPeriod($year, $month);
        if (! DailyConveyanceAuthorization::canSubmit($actor)) {
            abort(403);
        }

        $report = $this->findOrCreateMonthlyReport($actor, $year, $month);
        $count = $this->entriesForPeriod($actor->id, $year, $month)->count();
        if ($count < 1) {
            throw new InvalidArgumentException('Cannot submit an empty conveyance report.');
        }
        if (! in_array($report->status, [
            DailyConveyanceMonthlyReport::STATUS_DRAFT,
            DailyConveyanceMonthlyReport::STATUS_REJECTED,
        ], true)) {
            throw new InvalidArgumentException('Only draft or rejected reports can be submitted.');
        }

        $report->forceFill([
            'status' => DailyConveyanceMonthlyReport::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'submitted_by' => $actor->id,
            'rejection_reason' => null,
            'reviewed_at' => null,
            'reviewed_by' => null,
            'approved_at' => null,
            'approved_by' => null,
        ])->save();

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.submitted',
            module: 'reporting',
            model: $report,
            newValues: ['status' => $report->status, 'year' => $year, 'month' => $month],
        );

        return $report->fresh();
    }

    public function approve(User $actor, DailyConveyanceMonthlyReport $report): DailyConveyanceMonthlyReport
    {
        if (! DailyConveyanceAuthorization::canApprove($actor)) {
            abort(403);
        }
        if ((int) $actor->id === (int) $report->user_id) {
            throw new InvalidArgumentException('You cannot approve your own conveyance report.');
        }
        if ($report->status !== DailyConveyanceMonthlyReport::STATUS_SUBMITTED) {
            throw new InvalidArgumentException('Only submitted reports can be approved.');
        }

        $report->forceFill([
            'status' => DailyConveyanceMonthlyReport::STATUS_APPROVED,
            'approved_at' => now(),
            'approved_by' => $actor->id,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->id,
            'rejection_reason' => null,
        ])->save();

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.approved',
            module: 'reporting',
            model: $report,
            newValues: ['status' => $report->status],
        );

        return $report->fresh();
    }

    public function reject(User $actor, DailyConveyanceMonthlyReport $report, string $reason): DailyConveyanceMonthlyReport
    {
        if (! DailyConveyanceAuthorization::canReject($actor)) {
            abort(403);
        }
        if ((int) $actor->id === (int) $report->user_id) {
            throw new InvalidArgumentException('You cannot reject your own conveyance report.');
        }
        if ($report->status !== DailyConveyanceMonthlyReport::STATUS_SUBMITTED) {
            throw new InvalidArgumentException('Only submitted reports can be rejected.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        $report->forceFill([
            'status' => DailyConveyanceMonthlyReport::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->id,
            'approved_at' => null,
            'approved_by' => null,
        ])->save();

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.rejected',
            module: 'reporting',
            model: $report,
            newValues: ['status' => $report->status, 'rejection_reason' => $reason],
        );

        return $report->fresh();
    }

    public function lock(User $actor, DailyConveyanceMonthlyReport $report): DailyConveyanceMonthlyReport
    {
        if (! DailyConveyanceAuthorization::canUnlock($actor)) {
            abort(403);
        }
        if ($report->status !== DailyConveyanceMonthlyReport::STATUS_APPROVED) {
            throw new InvalidArgumentException('Only approved reports can be locked.');
        }

        $report->forceFill([
            'status' => DailyConveyanceMonthlyReport::STATUS_LOCKED,
        ])->save();

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.locked',
            module: 'reporting',
            model: $report,
            newValues: ['status' => $report->status],
        );

        return $report->fresh();
    }

    public function unlock(User $actor, DailyConveyanceMonthlyReport $report): DailyConveyanceMonthlyReport
    {
        if (! DailyConveyanceAuthorization::canUnlock($actor)) {
            abort(403);
        }
        if (! in_array($report->status, [
            DailyConveyanceMonthlyReport::STATUS_APPROVED,
            DailyConveyanceMonthlyReport::STATUS_LOCKED,
        ], true)) {
            throw new InvalidArgumentException('Only approved or locked reports can be unlocked.');
        }

        $report->forceFill([
            'status' => DailyConveyanceMonthlyReport::STATUS_DRAFT,
            'approved_at' => null,
            'approved_by' => null,
        ])->save();

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.unlocked',
            module: 'reporting',
            model: $report,
            newValues: ['status' => $report->status],
        );

        return $report->fresh();
    }

    public function eligibleEmployees(User $actor, ?string $search = null): Collection
    {
        if (! DailyConveyanceAuthorization::canViewAll($actor)) {
            return collect([[
                'id' => $actor->id,
                'name' => $actor->name,
                'employee_code' => $actor->employee_code,
                'designation' => $actor->designation,
                'roles' => $actor->getRoleNames()->values()->all(),
            ]]);
        }

        $query = User::query()
            ->where('organization_id', $actor->organization_id)
            ->where('is_active', true)
            ->orderBy('name');

        if ($search) {
            $term = '%'.strtolower(trim($search)).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(employee_code, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$term]);
            });
        }

        return $query->with('roles')->limit(50)->get()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'employee_code' => $u->employee_code,
            'designation' => $u->designation,
            'roles' => $u->getRoleNames()->values()->all(),
        ]);
    }

    /**
     * Accounts / Super Admin employee monthly summary (aggregates only — no trip N+1).
     *
     * @return array{rows: list<array<string, mixed>>, year: int, month: int, independence_note: string}
     */
    public function employeeMonthlySummaries(
        User $actor,
        int $year,
        int $month,
        ?int $userId = null,
        ?string $status = null,
        ?string $dueFilter = null,
        ?string $search = null,
    ): array {
        if (! DailyConveyanceAuthorization::canViewAll($actor)) {
            abort(403, 'You are not allowed to view employee monthly summaries.');
        }

        $this->assertPeriod($year, $month);
        [$start, $endExclusive] = $this->periodBounds($year, $month);
        $orgId = $actor->organization_id;

        $conveyanceByUser = DailyConveyanceEntry::query()
            ->selectRaw('user_id, COALESCE(SUM(amount), 0) as conveyance_total, COUNT(*) as entry_count')
            ->where('organization_id', $orgId)
            ->where('conveyance_date', '>=', $start->toDateString())
            ->where('conveyance_date', '<', $endExclusive->toDateString())
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $dayByUser = DailyConveyanceDaySummary::query()
            ->selectRaw('user_id, COALESCE(SUM(food_cost), 0) as food_total, COALESCE(SUM(miscellaneous_cost), 0) as miscellaneous_total, COALESCE(SUM(advance_received), 0) as advance_total')
            ->where('organization_id', $orgId)
            ->where('conveyance_date', '>=', $start->toDateString())
            ->where('conveyance_date', '<', $endExclusive->toDateString())
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $reports = DailyConveyanceMonthlyReport::query()
            ->where('organization_id', $orgId)
            ->where('report_year', $year)
            ->where('report_month', $month)
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->get()
            ->keyBy('user_id');

        $userIds = $conveyanceByUser->keys()
            ->merge($dayByUser->keys())
            ->merge($reports->keys())
            ->unique()
            ->values();

        if ($userIds->isEmpty()) {
            return [
                'rows' => [],
                'year' => $year,
                'month' => $month,
                'independence_note' => 'This report is calculated independently for the selected month. No prior-month balance is carried forward.',
            ];
        }

        $usersQuery = User::query()
            ->where('organization_id', $orgId)
            ->whereIn('id', $userIds)
            ->with('roles')
            ->orderBy('name');

        if ($search) {
            $term = '%'.strtolower(trim($search)).'%';
            $usersQuery->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(employee_code, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$term]);
            });
        }

        $rows = [];
        foreach ($usersQuery->get() as $user) {
            $report = $reports->get($user->id);
            if ($status && (! $report || $report->status !== $status)) {
                continue;
            }

            $totals = DailyConveyanceTotals::compose(
                $conveyanceByUser->get($user->id)?->conveyance_total ?? 0,
                $dayByUser->get($user->id)?->food_total ?? 0,
                $dayByUser->get($user->id)?->miscellaneous_total ?? 0,
                $dayByUser->get($user->id)?->advance_total ?? 0,
            );

            if ($dueFilter === 'due' && $totals['due_to_employee'] <= 0) {
                continue;
            }
            if ($dueFilter === 'excess' && $totals['excess_advance'] <= 0) {
                continue;
            }
            if ($dueFilter === 'settled' && abs($totals['net_position']) > 0.009) {
                continue;
            }

            $rows[] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'employee_code' => $user->employee_code,
                'designation' => $user->designation,
                'department' => $user->department,
                'roles' => $user->getRoleNames()->values()->all(),
                'conveyance_total' => $totals['conveyance_total'],
                'food_total' => $totals['food_cost'],
                'miscellaneous_total' => $totals['miscellaneous_cost'],
                'gross_total' => $totals['gross_cost'],
                'advance_total' => $totals['advance_received'],
                'due_to_employee' => $totals['due_to_employee'],
                'excess_advance' => $totals['excess_advance'],
                'net_position' => $totals['net_position'],
                'net_label' => $totals['net_label'],
                'entry_count' => (int) ($conveyanceByUser->get($user->id)?->entry_count ?? 0),
                'status' => $report?->status ?? DailyConveyanceMonthlyReport::STATUS_DRAFT,
                'report_id' => $report?->id,
                'submitted_at' => $report?->submitted_at?->toIso8601String(),
            ];
        }

        return [
            'rows' => $rows,
            'year' => $year,
            'month' => $month,
            'independence_note' => 'This report is calculated independently for the selected month. No prior-month balance is carried forward.',
        ];
    }

    public function entriesForPeriod(int $userId, int $year, int $month): Collection
    {
        [$start, $endExclusive] = $this->periodBounds($year, $month);

        return DailyConveyanceEntry::query()
            ->where('user_id', $userId)
            ->where('conveyance_date', '>=', $start->toDateString())
            ->where('conveyance_date', '<', $endExclusive->toDateString())
            ->orderBy('conveyance_date')
            ->orderBy('departure_time')
            ->orderBy('id')
            ->get();
    }

    public function daySummariesForPeriod(int $userId, int $year, int $month): Collection
    {
        [$start, $endExclusive] = $this->periodBounds($year, $month);

        return DailyConveyanceDaySummary::query()
            ->where('user_id', $userId)
            ->where('conveyance_date', '>=', $start->toDateString())
            ->where('conveyance_date', '<', $endExclusive->toDateString())
            ->orderBy('conveyance_date')
            ->get();
    }

    public function monthlyTotal(int $userId, int $year, int $month): float
    {
        return round((float) $this->entriesForPeriod($userId, $year, $month)->sum('amount'), 2);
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
     *     net_label: string
     * }
     */
    public function monthlyTotals(int $userId, int $year, int $month): array
    {
        return $this->monthlyTotalsFromCollections(
            $this->entriesForPeriod($userId, $year, $month),
            $this->daySummariesForPeriod($userId, $year, $month),
        );
    }

    /**
     * @param  Collection<int, DailyConveyanceEntry>  $entries
     * @param  Collection<int, DailyConveyanceDaySummary>  $daySummaries
     * @return array{
     *     conveyance_total: float,
     *     food_cost: float,
     *     miscellaneous_cost: float,
     *     gross_cost: float,
     *     advance_received: float,
     *     net_position: float,
     *     due_to_employee: float,
     *     excess_advance: float,
     *     net_label: string
     * }
     */
    public function monthlyTotalsFromCollections(Collection $entries, Collection $daySummaries): array
    {
        return DailyConveyanceTotals::compose(
            $entries->sum(fn ($e) => (float) $e->amount),
            $daySummaries->sum(fn ($s) => (float) $s->food_cost),
            $daySummaries->sum(fn ($s) => (float) $s->miscellaneous_cost),
            $daySummaries->sum(fn ($s) => (float) $s->advance_received),
        );
    }

    /**
     * Build PDF/report dataset without re-checking auth against the owner (caller must authorize).
     *
     * @return array{groups: list<array<string, mixed>>, monthly: array<string, float|string>, entry_count: int}
     */
    public function buildPeriodDataset(int $userId, int $year, int $month): array
    {
        $entries = $this->entriesForPeriod($userId, $year, $month);
        $daySummaries = $this->daySummariesForPeriod($userId, $year, $month)
            ->keyBy(fn (DailyConveyanceDaySummary $s) => $s->conveyance_date->format('Y-m-d'));

        $groups = [];
        $serial = 1;
        $monthlyConveyance = 0.0;
        $monthlyFood = 0.0;
        $monthlyMisc = 0.0;
        $monthlyAdvance = 0.0;

        $dates = $entries->map(fn ($e) => $e->conveyance_date->format('Y-m-d'))
            ->merge($daySummaries->keys())
            ->unique()
            ->sort()
            ->values();

        foreach ($dates as $date) {
            $dayEntries = $entries->filter(fn ($e) => $e->conveyance_date->format('Y-m-d') === $date)
                ->sortBy('departure_time')
                ->values();
            $summary = $daySummaries->get($date);
            $dayConveyance = 0.0;
            $rows = [];
            foreach ($dayEntries as $entry) {
                $amount = (float) $entry->amount;
                $dayConveyance += $amount;
                $rows[] = $this->entryPayload($entry, $serial++);
            }

            $totals = DailyConveyanceTotals::compose(
                $dayConveyance,
                $summary?->food_cost,
                $summary?->miscellaneous_cost,
                $summary?->advance_received,
            );

            $monthlyConveyance += $totals['conveyance_total'];
            $monthlyFood += $totals['food_cost'];
            $monthlyMisc += $totals['miscellaneous_cost'];
            $monthlyAdvance += $totals['advance_received'];

            $groups[] = [
                'date' => $date,
                'date_label' => Carbon::parse($date)->format('d M Y'),
                'entries' => $rows,
                'totals' => $totals,
                'miscellaneous_description' => $summary?->miscellaneous_description,
                'advance_reference' => $summary?->advance_reference,
                'day_remarks' => $summary?->remarks,
            ];
        }

        $monthly = DailyConveyanceTotals::compose(
            $monthlyConveyance,
            $monthlyFood,
            $monthlyMisc,
            $monthlyAdvance,
        );

        return [
            'groups' => $groups,
            'monthly' => $monthly,
            'entry_count' => $entries->count(),
        ];
    }

    protected function ephemeralReport(User $owner, int $year, int $month): DailyConveyanceMonthlyReport
    {
        return new DailyConveyanceMonthlyReport([
            'organization_id' => $owner->organization_id,
            'user_id' => $owner->id,
            'report_year' => $year,
            'report_month' => $month,
            'status' => DailyConveyanceMonthlyReport::STATUS_DRAFT,
        ]);
    }

    protected function entryPayload(DailyConveyanceEntry $entry, int $serial): array
    {
        return [
            'id' => $entry->id,
            'serial' => $serial,
            'conveyance_date' => $entry->conveyance_date?->format('Y-m-d'),
            'date_label' => $entry->conveyance_date?->format('d M Y'),
            'started_from' => $entry->started_from,
            'departure_time' => substr((string) $entry->departure_time, 0, 8),
            'departure_time_label' => $this->formatTime12((string) $entry->departure_time),
            'destination' => $entry->destination,
            'arrival_time' => substr((string) $entry->arrival_time, 0, 8),
            'arrival_time_label' => $this->formatTime12((string) $entry->arrival_time),
            'transport_means' => $entry->transport_means,
            'other_transport_means' => $entry->other_transport_means,
            'means_label' => $entry->transportMeansLabel(),
            'amount' => (float) $entry->amount,
            'remarks' => $entry->remarks,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $daySummaries
     * @return array<string, array<string, mixed>>
     */
    protected function indexDaySummaryPayloads(array $daySummaries): array
    {
        $indexed = [];
        foreach ($daySummaries as $row) {
            $date = Carbon::parse($row['conveyance_date'])->toDateString();
            $indexed[$date] = $row;
        }

        return $indexed;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function upsertDaySummaryLocked(
        User $actor,
        User $owner,
        string $date,
        array $payload
    ): DailyConveyanceDaySummary {
        $food = DailyConveyanceTotals::money($payload['food_cost'] ?? 0);
        $misc = DailyConveyanceTotals::money($payload['miscellaneous_cost'] ?? 0);
        $advance = DailyConveyanceTotals::money($payload['advance_received'] ?? 0);
        $miscDesc = trim((string) ($payload['miscellaneous_description'] ?? ''));
        $advanceRef = trim((string) ($payload['advance_reference'] ?? ''));
        $remarks = isset($payload['remarks']) ? trim((string) $payload['remarks']) : null;

        if ($misc > 0 && $miscDesc === '') {
            throw new InvalidArgumentException('Miscellaneous description is required when miscellaneous cost is greater than zero.');
        }
        if ($advance > 0 && $advanceRef === '') {
            throw new InvalidArgumentException('Advance reference is required when advance received is greater than zero.');
        }
        if ($food < 0 || $misc < 0 || $advance < 0) {
            throw new InvalidArgumentException('Day-level costs and advances cannot be negative.');
        }

        /** @var DailyConveyanceDaySummary|null $existing */
        $existing = DailyConveyanceDaySummary::withTrashed()
            ->where('organization_id', $owner->organization_id)
            ->where('user_id', $owner->id)
            ->whereDate('conveyance_date', $date)
            ->lockForUpdate()
            ->first();

        $attributes = [
            'food_cost' => $food,
            'miscellaneous_cost' => $misc,
            'miscellaneous_description' => $misc > 0 ? $miscDesc : ($miscDesc !== '' ? $miscDesc : null),
            'advance_received' => $advance,
            'advance_reference' => $advance > 0 ? $advanceRef : ($advanceRef !== '' ? $advanceRef : null),
            'remarks' => $remarks !== null && $remarks !== '' ? $remarks : null,
            'updated_by' => $actor->id,
        ];

        if ($existing) {
            $old = $existing->only([
                'food_cost',
                'miscellaneous_cost',
                'miscellaneous_description',
                'advance_received',
                'advance_reference',
                'remarks',
                'deleted_at',
            ]);

            if ($existing->trashed()) {
                $existing->restore();
            }

            $existing->fill($attributes)->save();

            AuditService::logSensitiveAction(
                event: 'daily_conveyance.day_summary_updated',
                module: 'reporting',
                model: $existing,
                oldValues: $old,
                newValues: $existing->only([
                    'conveyance_date',
                    'food_cost',
                    'miscellaneous_cost',
                    'miscellaneous_description',
                    'advance_received',
                    'advance_reference',
                    'remarks',
                    'deleted_at',
                ]),
            );

            return $existing->fresh();
        }

        $created = DailyConveyanceDaySummary::query()->create([
            'organization_id' => $owner->organization_id,
            'user_id' => $owner->id,
            'conveyance_date' => $date,
            'created_by' => $actor->id,
            ...$attributes,
        ]);

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.day_summary_created',
            module: 'reporting',
            model: $created,
            newValues: $created->only([
                'conveyance_date',
                'food_cost',
                'miscellaneous_cost',
                'miscellaneous_description',
                'advance_received',
                'advance_reference',
            ]),
        );

        return $created;
    }

    public function formatTime12(string $time): string
    {
        try {
            return Carbon::createFromFormat('H:i:s', strlen($time) === 5 ? $time.':00' : substr($time, 0, 8))
                ->format('h:i A');
        } catch (\Throwable) {
            try {
                return Carbon::parse($time)->format('h:i A');
            } catch (\Throwable) {
                return $time;
            }
        }
    }
}
