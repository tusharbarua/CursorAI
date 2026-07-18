<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Models\User;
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
        $total = (float) $entries->sum(fn ($e) => (float) $e->amount);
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
            'monthly_total' => round($total, 2),
            'entry_count' => $entries->count(),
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
        $groups = [];
        $serial = 1;
        $monthlyTotal = 0.0;

        foreach ($entries->groupBy(fn ($e) => $e->conveyance_date->format('Y-m-d')) as $date => $dayEntries) {
            $dayTotal = 0.0;
            $rows = [];
            foreach ($dayEntries->sortBy('departure_time') as $entry) {
                $amount = (float) $entry->amount;
                $dayTotal += $amount;
                $monthlyTotal += $amount;
                $rows[] = $this->entryPayload($entry, $serial++);
            }
            $groups[] = [
                'date' => $date,
                'date_label' => Carbon::parse($date)->format('d M Y'),
                'daily_total' => round($dayTotal, 2),
                'entries' => $rows,
            ];
        }

        return [
            'groups' => $groups,
            'monthly_total' => round($monthlyTotal, 2),
            'entry_count' => $entries->count(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function createEntries(User $actor, int $targetUserId, array $rows): Collection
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

        return DB::transaction(function () use ($actor, $owner, $rows) {
            $created = collect();

            foreach ($rows as $row) {
                $date = Carbon::parse($row['conveyance_date'])->startOfDay();
                if ($date->lt(DailyConveyanceAuthorization::earliestDate())) {
                    throw new InvalidArgumentException('Conveyance date cannot be before January 1, 2026.');
                }

                $report = $this->findOrCreateMonthlyReport($owner, (int) $date->year, (int) $date->month);
                if (! DailyConveyanceAuthorization::canEditReport($actor, $report)) {
                    throw new InvalidArgumentException('This monthly report is not editable.');
                }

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
            }

            return $created;
        });
    }

    public function updateEntry(User $actor, DailyConveyanceEntry $entry, array $data): DailyConveyanceEntry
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

        // Keep entry within the same monthly report period.
        if ((int) $date->year !== (int) $report->report_year || (int) $date->month !== (int) $report->report_month) {
            throw new InvalidArgumentException('Entry date must belong to the selected report month.');
        }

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

        return $entry->fresh();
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

        AuditService::logSensitiveAction(
            event: 'daily_conveyance.entry_deleted',
            module: 'reporting',
            model: $entry,
            oldValues: $entry->only(['id', 'conveyance_date', 'amount']),
        );

        $entry->delete();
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

    public function monthlyTotal(int $userId, int $year, int $month): float
    {
        return round((float) $this->entriesForPeriod($userId, $year, $month)->sum('amount'), 2);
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
