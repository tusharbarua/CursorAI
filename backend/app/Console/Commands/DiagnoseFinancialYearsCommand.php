<?php

namespace App\Console\Commands;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Services\FinancialYearService;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Core\Models\Organization;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * READ-ONLY diagnosis of financial years / fiscal periods for a posting date.
 */
class DiagnoseFinancialYearsCommand extends Command
{
    protected $signature = 'accounting:diagnose-financial-years
                            {--organization=1 : Organization ID}
                            {--date= : Entry/invoice date (Y-m-d), defaults to today}';

    protected $description = 'READ-ONLY: report financial years and whether a date is covered for posting';

    public function handle(FinancialYearService $years): int
    {
        $orgId = (int) $this->option('organization');
        $date = trim((string) ($this->option('date') ?: now()->toDateString()));

        if (! Schema::hasTable('financial_years')) {
            $this->error('financial_years table missing.');

            return self::FAILURE;
        }

        if (! Organization::query()->whereKey($orgId)->exists()) {
            $this->error("Organization {$orgId} does not exist.");

            return self::FAILURE;
        }

        $this->info('MODE: READ-ONLY (SELECT only). No financial years, periods, or journals will be modified.');
        $this->line("Organization ID: {$orgId}");
        $this->line("As-of date: {$date} (".Carbon::parse($date)->format('j F Y').')');
        $this->newLine();

        $report = $years->diagnose($orgId, $date);

        $this->info('=== FINANCIAL YEARS ===');
        if ($report['years']->isEmpty()) {
            $this->warn('(none)');
        }
        foreach ($report['years'] as $year) {
            /** @var FinancialYear $year */
            $this->line(sprintf(
                '  #%d %s code=%s %s → %s active=%s closed=%s periods=%d',
                $year->id,
                $year->name,
                $year->code,
                $year->start_date->toDateString(),
                $year->end_date->toDateString(),
                $year->is_active ? 'yes' : 'no',
                $year->is_closed ? 'yes' : 'no',
                (int) ($year->fiscal_periods_count ?? 0)
            ));
        }

        $this->newLine();
        $this->info('=== DATE COVERAGE ===');
        $this->line('Covered by any year: '.($report['date_covered_by_any_year'] ? 'yes' : 'NO'));
        $this->line('Covered by ACTIVE year: '.($report['date_covered_by_active_year'] ? 'yes' : 'NO'));
        if ($report['covering_year']) {
            $y = $report['covering_year'];
            $this->line("Covering year: #{$y->id} {$y->name} (active=".($y->is_active ? 'yes' : 'no').')');
        }
        if ($report['period_for_date']) {
            /** @var FiscalPeriod $p */
            $p = $report['period_for_date'];
            $this->line(sprintf(
                'Period for date: #%d %s %s → %s status=%s',
                $p->id,
                $p->name,
                $p->start_date->toDateString(),
                $p->end_date->toDateString(),
                $p->is_closed ? 'closed' : 'open'
            ));
        } else {
            $this->warn('Period for date: none');
        }
        $this->line('Period open: '.($report['period_open'] ? 'yes' : 'no'));

        $monthStart = Carbon::parse($date)->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($date)->endOfMonth()->toDateString();
        $this->line("Journals with entry_date in {$monthStart} → {$monthEnd}: {$report['journals_in_month']}");

        if ($report['overlapping_year_pairs'] !== []) {
            $this->newLine();
            $this->warn('Overlapping year pairs detected:');
            foreach ($report['overlapping_year_pairs'] as [$a, $b]) {
                $this->line("  #{$a} overlaps #{$b}");
            }
        }

        $this->newLine();
        if ($report['date_covered_by_active_year'] && $report['period_open']) {
            $this->info('Posting readiness for date: OK (active year + open period).');
        } else {
            $this->error('Posting readiness for date: BLOCKED — configure/activate FY and ensure the monthly period is open.');
            $this->line('Suggested FY for Bangladesh convention: FY 2026-2027, 2026-07-01 → 2027-06-30 (do not create until reviewed).');
        }

        $this->newLine();
        $this->info('Diagnosis complete. No data was modified.');

        return self::SUCCESS;
    }
}
