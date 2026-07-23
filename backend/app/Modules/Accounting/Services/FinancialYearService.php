<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Core\Models\Organization;
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinancialYearService
{
    public function __construct(
        protected AccountingPeriodService $periods
    ) {}

    /**
     * @param  array{name:string,code?:string|null,start_date:string,end_date:string,is_active?:bool}  $data
     */
    public function create(int $organizationId, array $data, ?int $userId = null): FinancialYear
    {
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();

        if ($end->lte($start)) {
            throw new InvalidArgumentException('Start date must be before end date.');
        }

        $this->assertNoOverlap($organizationId, $start->toDateString(), $end->toDateString());

        $wantActive = (bool) ($data['is_active'] ?? false);
        if ($wantActive) {
            $this->assertNoOtherActive($organizationId);
        }

        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '') {
            $code = $this->defaultCode($start, $end);
        }

        return DB::transaction(function () use ($organizationId, $data, $start, $end, $wantActive, $code, $userId) {
            $payload = [
                'organization_id' => $organizationId,
                'name' => $data['name'],
                'code' => $code,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'is_active' => $wantActive,
                'is_closed' => false,
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('financial_years', 'created_by') && $userId) {
                $payload['created_by'] = $userId;
            }

            $year = FinancialYear::query()->create($payload);
            $this->periods->ensurePeriodsForFinancialYear($year);

            AuditService::logSensitiveAction(
                event: 'accounting.financial_year.created',
                module: 'accounting',
                model: $year,
                newValues: [
                    'name' => $year->name,
                    'code' => $year->code,
                    'start_date' => $year->start_date?->toDateString(),
                    'end_date' => $year->end_date?->toDateString(),
                    'is_active' => $year->is_active,
                ],
                description: "Financial year {$year->name} created",
            );

            return $year->load('fiscalPeriods');
        });
    }

    public function activate(FinancialYear $year, int $userId): FinancialYear
    {
        $this->assertOrgYear($year);

        if ($year->is_closed) {
            throw new InvalidArgumentException('A closed financial year cannot be activated.');
        }

        if ($year->is_active) {
            return $year->load('fiscalPeriods');
        }

        $this->assertNoOtherActive((int) $year->organization_id, (int) $year->id);

        $old = ['is_active' => false];
        $year->update(['is_active' => true]);

        AuditService::logSensitiveAction(
            event: 'accounting.financial_year.activated',
            module: 'accounting',
            model: $year,
            oldValues: $old,
            newValues: ['is_active' => true, 'activated_by' => $userId],
            description: "Financial year {$year->name} activated",
        );

        return $year->fresh()->load('fiscalPeriods');
    }

    public function deactivate(FinancialYear $year, int $userId): FinancialYear
    {
        $this->assertOrgYear($year);

        if (! $year->is_active) {
            return $year->load('fiscalPeriods');
        }

        $old = ['is_active' => true];
        $year->update(['is_active' => false]);

        AuditService::logSensitiveAction(
            event: 'accounting.financial_year.deactivated',
            module: 'accounting',
            model: $year,
            oldValues: $old,
            newValues: ['is_active' => false, 'deactivated_by' => $userId],
            description: "Financial year {$year->name} deactivated",
        );

        return $year->fresh()->load('fiscalPeriods');
    }

    public function close(FinancialYear $year, int $userId): FinancialYear
    {
        $this->assertOrgYear($year);

        if ($year->is_closed) {
            throw new InvalidArgumentException('Financial year is already closed.');
        }

        return DB::transaction(function () use ($year, $userId) {
            $old = [
                'is_closed' => false,
                'is_active' => $year->is_active,
            ];

            $year->update([
                'is_closed' => true,
                'is_active' => false,
                'closed_at' => now(),
                'closed_by' => $userId,
            ]);

            FiscalPeriod::query()
                ->where('financial_year_id', $year->id)
                ->where('is_closed', false)
                ->update([
                    'is_closed' => true,
                    'closed_at' => now(),
                    'closed_by' => $userId,
                ]);

            AuditService::logSensitiveAction(
                event: 'accounting.financial_year.closed',
                module: 'accounting',
                model: $year,
                oldValues: $old,
                newValues: ['is_closed' => true, 'is_active' => false, 'closed_by' => $userId],
                description: "Financial year {$year->name} closed",
            );

            return $year->fresh()->load('fiscalPeriods');
        });
    }

    /**
     * @return list<FiscalPeriod>
     */
    public function generatePeriods(FinancialYear $year): array
    {
        $this->assertOrgYear($year);

        if ($year->is_closed) {
            throw new InvalidArgumentException('Cannot generate periods for a closed financial year.');
        }

        $periods = $this->periods->ensurePeriodsForFinancialYear($year);

        AuditService::logSensitiveAction(
            event: 'accounting.financial_year.periods_generated',
            module: 'accounting',
            model: $year,
            newValues: ['period_count' => count($periods)],
            description: "Ensured monthly periods for {$year->name}",
        );

        return $periods;
    }

    public function closePeriod(FiscalPeriod $period, int $userId): FiscalPeriod
    {
        $this->assertOrgPeriod($period);

        if ($period->is_closed) {
            throw new InvalidArgumentException('Fiscal period is already closed.');
        }

        $openIssues = $this->unresolvedClosingConditions($period);
        if ($openIssues !== []) {
            throw new InvalidArgumentException(
                'Period cannot be closed: '.implode(' ', $openIssues)
            );
        }

        $period->update([
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => $userId,
        ]);

        AuditService::logSensitiveAction(
            event: 'accounting.fiscal_period.closed',
            module: 'accounting',
            model: $period,
            oldValues: ['is_closed' => false],
            newValues: ['is_closed' => true, 'closed_by' => $userId],
            description: "Fiscal period {$period->name} closed",
        );

        return $period->fresh();
    }

    public function reopenPeriod(FiscalPeriod $period, int $userId, string $reason): FiscalPeriod
    {
        $this->assertOrgPeriod($period);

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('A reason is required to reopen a closed fiscal period.');
        }

        if (! $period->is_closed) {
            return $period;
        }

        $year = $period->financialYear;
        if ($year?->is_closed) {
            throw new InvalidArgumentException('Cannot reopen a period in a closed financial year.');
        }

        $period->update([
            'is_closed' => false,
            'closed_at' => null,
            'closed_by' => null,
        ]);

        AuditService::logSensitiveAction(
            event: 'accounting.fiscal_period.reopened',
            module: 'accounting',
            model: $period,
            oldValues: ['is_closed' => true],
            newValues: ['is_closed' => false, 'reopened_by' => $userId, 'reason' => $reason],
            description: "Fiscal period {$period->name} reopened: {$reason}",
        );

        return $period->fresh();
    }

    public function assertDeletable(FinancialYear $year): void
    {
        $journalCount = JournalEntry::query()
            ->where('organization_id', $year->organization_id)
            ->where('financial_year_id', $year->id)
            ->count();

        if ($journalCount > 0) {
            throw new InvalidArgumentException(
                "Cannot delete financial year {$year->name}: {$journalCount} journal(s) are posted in this year."
            );
        }
    }

    /**
     * @return list<string>
     */
    public function unresolvedClosingConditions(FiscalPeriod $period): array
    {
        $issues = [];

        // Draft journals dated in the period block closing.
        $draftCount = JournalEntry::query()
            ->where('organization_id', $period->organization_id)
            ->where('status', 'draft')
            ->whereDate('entry_date', '>=', $period->start_date)
            ->whereDate('entry_date', '<=', $period->end_date)
            ->count();

        if ($draftCount > 0) {
            $issues[] = "{$draftCount} draft journal entry(ies) remain in this period.";
        }

        return $issues;
    }

    public function findOverlapping(
        int $organizationId,
        string $startDate,
        string $endDate,
        ?int $excludeId = null
    ): ?FinancialYear {
        return FinancialYear::query()
            ->where('organization_id', $organizationId)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->orderBy('start_date')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function diagnose(int $organizationId, string $asOfDate): array
    {
        $date = Carbon::parse($asOfDate)->toDateString();
        $years = FinancialYear::query()
            ->where('organization_id', $organizationId)
            ->withCount('fiscalPeriods')
            ->orderBy('start_date')
            ->get();

        $covering = $years->first(function (FinancialYear $y) use ($date) {
            return $y->start_date->toDateString() <= $date && $y->end_date->toDateString() >= $date;
        });

        $activeCovering = $years->first(function (FinancialYear $y) use ($date) {
            return $y->is_active
                && ! $y->is_closed
                && $y->start_date->toDateString() <= $date
                && $y->end_date->toDateString() >= $date;
        });

        $julyPeriod = null;
        if ($covering) {
            $julyPeriod = FiscalPeriod::query()
                ->where('financial_year_id', $covering->id)
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date)
                ->first();
        }

        $journalsInMonth = JournalEntry::query()
            ->where('organization_id', $organizationId)
            ->whereDate('entry_date', '>=', Carbon::parse($date)->startOfMonth()->toDateString())
            ->whereDate('entry_date', '<=', Carbon::parse($date)->endOfMonth()->toDateString())
            ->count();

        $overlaps = [];
        foreach ($years as $a) {
            foreach ($years as $b) {
                if ($a->id >= $b->id) {
                    continue;
                }
                if ($a->start_date <= $b->end_date && $b->start_date <= $a->end_date) {
                    $overlaps[] = [$a->id, $b->id];
                }
            }
        }

        return [
            'organization_id' => $organizationId,
            'as_of_date' => $date,
            'years' => $years,
            'covering_year' => $covering,
            'active_covering_year' => $activeCovering,
            'period_for_date' => $julyPeriod,
            'date_covered_by_any_year' => (bool) $covering,
            'date_covered_by_active_year' => (bool) $activeCovering,
            'period_open' => $julyPeriod ? ! $julyPeriod->is_closed : false,
            'journals_in_month' => $journalsInMonth,
            'overlapping_year_pairs' => $overlaps,
        ];
    }

    /**
     * Idempotent controlled setup for a named FY range.
     *
     * @return array{year: FinancialYear, created: bool, periods_created: int, activated: bool}
     */
    public function setupIdempotent(
        int $organizationId,
        string $name,
        string $startDate,
        string $endDate,
        bool $activate,
        ?int $userId = null
    ): array {
        if (! Organization::query()->whereKey($organizationId)->exists()) {
            throw new InvalidArgumentException("Organization {$organizationId} does not exist.");
        }

        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        $existingExact = FinancialYear::query()
            ->where('organization_id', $organizationId)
            ->whereDate('start_date', $start)
            ->whereDate('end_date', $end)
            ->first();

        if ($existingExact) {
            $beforeCount = FiscalPeriod::query()->where('financial_year_id', $existingExact->id)->count();
            $this->periods->ensurePeriodsForFinancialYear($existingExact);
            $afterCount = FiscalPeriod::query()->where('financial_year_id', $existingExact->id)->count();
            $activated = false;
            if ($activate && ! $existingExact->is_active) {
                $this->activate($existingExact, $userId ?? 0);
                $activated = true;
            }

            return [
                'year' => $existingExact->fresh()->load('fiscalPeriods'),
                'created' => false,
                'periods_created' => max(0, $afterCount - $beforeCount),
                'activated' => $activated,
            ];
        }

        $overlap = $this->findOverlapping($organizationId, $start, $end);
        if ($overlap) {
            throw new InvalidArgumentException(
                "Overlapping financial year exists: #{$overlap->id} {$overlap->name} ({$overlap->start_date->toDateString()} – {$overlap->end_date->toDateString()})."
            );
        }

        $year = $this->create($organizationId, [
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
            'is_active' => false,
        ], $userId);

        $activated = false;
        if ($activate) {
            $this->activate($year, $userId ?? 0);
            $activated = true;
        }

        return [
            'year' => $year->fresh()->load('fiscalPeriods'),
            'created' => true,
            'periods_created' => $year->fiscalPeriods()->count(),
            'activated' => $activated,
        ];
    }

    protected function assertNoOverlap(int $organizationId, string $start, string $end, ?int $excludeId = null): void
    {
        $overlap = $this->findOverlapping($organizationId, $start, $end, $excludeId);
        if ($overlap) {
            throw new InvalidArgumentException(
                "Financial year overlaps existing year #{$overlap->id} {$overlap->name} ({$overlap->start_date->toDateString()} – {$overlap->end_date->toDateString()})."
            );
        }
    }

    protected function assertNoOtherActive(int $organizationId, ?int $excludeId = null): void
    {
        $other = FinancialYear::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->first();

        if ($other) {
            throw new InvalidArgumentException(
                "Another financial year is already active (#{$other->id} {$other->name}). Deactivate it explicitly before activating another."
            );
        }
    }

    protected function assertOrgYear(FinancialYear $year): void
    {
        if (! $year->exists) {
            throw new InvalidArgumentException('Financial year not found.');
        }
    }

    protected function assertOrgPeriod(FiscalPeriod $period): void
    {
        if (! $period->exists) {
            throw new InvalidArgumentException('Fiscal period not found.');
        }
    }

    protected function defaultCode(Carbon $start, Carbon $end): string
    {
        return sprintf('FY%s-%s', $start->format('Y'), $end->format('y'));
    }
}
