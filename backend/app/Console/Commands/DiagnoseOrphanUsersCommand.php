<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only diagnosis of orphan / numbered-email login patterns.
 * Recommends only — never deletes users or employees.
 */
class DiagnoseOrphanUsersCommand extends Command
{
    protected $signature = 'employees:diagnose-orphan-users
                            {--organization= : Limit to a single organization ID}
                            {--email-pattern= : Extra ILIKE pattern (default includes project.ctg%)}';

    protected $description = 'Report orphan users and numbered email collision patterns (read-only; no deletes)';

    public function handle(): int
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('employees')) {
            $this->error('users/employees tables missing.');

            return self::FAILURE;
        }

        $orgId = $this->option('organization');
        $extraPattern = $this->option('email-pattern');

        $this->info('Orphan user diagnosis (READ-ONLY — no deletes)');
        $this->newLine();

        $linkedIds = Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        $orphans = User::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) {
                $q->where('is_system_account', false)->orWhereNull('is_system_account');
            })
            ->whereNotIn('id', $linkedIds !== [] ? $linkedIds : [0])
            ->orderBy('email')
            ->get(['id', 'organization_id', 'name', 'email', 'is_active', 'created_at']);

        $this->line("Unlinked non-system users: {$orphans->count()}");
        foreach ($orphans->take(50) as $user) {
            $this->line(sprintf(
                '  - id=%d org=%d active=%s email=%s name=%s created=%s',
                $user->id,
                $user->organization_id,
                $user->is_active ? 'yes' : 'no',
                $user->email,
                $user->name,
                optional($user->created_at)?->toDateTimeString()
            ));
        }
        if ($orphans->count() > 50) {
            $this->line('  … truncated');
        }
        $this->newLine();

        $patterns = [
            'project.ctg%@%',
            '%ctg1@%',
            '%ctg2@%',
            '%[0-9]@%', // numbered local-part heuristic via regex below
        ];
        if (is_string($extraPattern) && $extraPattern !== '') {
            $patterns[] = $extraPattern;
        }

        $this->line('Numbered / project.ctg collision-style emails:');
        $suspects = User::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) {
                $q->whereRaw("email ~* 'project\\.ctg[0-9]*@'")
                    ->orWhereRaw("email ~* '[a-z0-9._%+-]+[0-9]+@'")
                    ->orWhere('email', 'ilike', 'project.ctg%@%');
            })
            ->orderBy('email')
            ->get(['id', 'organization_id', 'name', 'email', 'is_active', 'created_at']);

        if ($suspects->isEmpty()) {
            $this->line('  (none matched)');
        }

        foreach ($suspects as $user) {
            $linked = Employee::query()->where('user_id', $user->id)->first();
            $this->line(sprintf(
                '  - id=%d email=%s linked_employee=%s recommendation=%s',
                $user->id,
                $user->email,
                $linked ? "{$linked->employee_code} (#{$linked->id})" : 'NONE',
                $linked
                    ? 'Keep; investigate duplicate siblings only'
                    : 'Do NOT auto-delete. Prefer link via employees:link-existing-user or deactivate after human review'
            ));
        }

        $this->newLine();
        $this->warn('Recommendations only. Never hard-delete users/employees/reports from this command.');
        $this->line('For Abry-style linking (dry-run default):');
        $this->line('  php artisan employees:link-existing-user --email=USER_EMAIL --name="Full Name"');
        $this->line('Apply (explicit):');
        $this->line('  php artisan employees:link-existing-user --email=USER_EMAIL --name="Full Name" --role=engineer --apply --confirm=YES');

        return self::SUCCESS;
    }
}
