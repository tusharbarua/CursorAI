<?php

namespace App\Console\Commands;

use App\Modules\Accounting\Services\FinancialYearService;
use App\Modules\Core\Models\Organization;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Narrowly scoped, idempotent financial-year setup for controlled production use.
 * Requires explicit --confirm=YES. Does not modify unrelated years.
 */
class SetupFinancialYearCommand extends Command
{
    protected $signature = 'accounting:setup-financial-year
                            {--organization= : Organization ID (required)}
                            {--name= : Financial year name (required)}
                            {--start= : Start date Y-m-d (required)}
                            {--end= : End date Y-m-d (required)}
                            {--activate : Activate after create/ensure}
                            {--confirm= : Must be YES to proceed}';

    protected $description = 'Idempotent create/ensure of one financial year + monthly periods (requires --confirm=YES)';

    public function handle(FinancialYearService $years): int
    {
        if ($this->option('confirm') !== 'YES') {
            $this->error('REFUSED: pass --confirm=YES after reviewing diagnose output.');

            return self::FAILURE;
        }

        $orgId = (int) $this->option('organization');
        $name = trim((string) $this->option('name'));
        $start = trim((string) $this->option('start'));
        $end = trim((string) $this->option('end'));
        $activate = (bool) $this->option('activate');

        if ($orgId <= 0 || $name === '' || $start === '' || $end === '') {
            $this->error('Required: --organization --name --start --end --confirm=YES');

            return self::FAILURE;
        }

        if (! Organization::query()->whereKey($orgId)->exists()) {
            $this->error("Organization {$orgId} does not exist.");

            return self::FAILURE;
        }

        try {
            $result = $years->setupIdempotent($orgId, $name, $start, $end, $activate);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $year = $result['year'];
        $this->info($result['created'] ? 'Created financial year:' : 'Existing financial year reused (idempotent):');
        $this->line("  ID: {$year->id}");
        $this->line("  Name: {$year->name}");
        $this->line("  Code: {$year->code}");
        $this->line("  Start: {$year->start_date->toDateString()}");
        $this->line("  End: {$year->end_date->toDateString()}");
        $this->line('  Active: '.($year->is_active ? 'yes' : 'no'));
        $this->line('  Periods: '.$year->fiscalPeriods->count());
        $this->line('  Periods newly created this run: '.$result['periods_created']);
        $this->line('  Activated this run: '.($result['activated'] ? 'yes' : 'no'));

        foreach ($year->fiscalPeriods->sortBy('period_number') as $period) {
            $this->line(sprintf(
                '    #%d %s %s → %s [%s]',
                $period->id,
                $period->name,
                $period->start_date->toDateString(),
                $period->end_date->toDateString(),
                $period->is_closed ? 'closed' : 'open'
            ));
        }

        return self::SUCCESS;
    }
}
