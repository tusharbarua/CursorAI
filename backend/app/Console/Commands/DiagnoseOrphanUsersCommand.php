<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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

    /** @var list<string> */
    private const FOCUS_EMAILS = [
        'project.ctg@alektraepc.com',
        'project.ctg1@alektraepc.com',
        'project.ctg2@alektraepc.com',
    ];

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

        $this->line('Focus emails (project.ctg / project.ctg[0-9]+):');
        $focusUsers = User::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) {
                $q->whereIn(DB::raw('LOWER(email)'), array_map('strtolower', self::FOCUS_EMAILS))
                    ->orWhereRaw("email ~* '^project\\.ctg[0-9]+@'");
            })
            ->orderBy('email')
            ->get();

        if ($focusUsers->isEmpty()) {
            $this->line('  (none of the focus emails found)');
        } else {
            foreach ($focusUsers as $user) {
                $this->reportUserDetail($user);
            }
        }
        $this->newLine();

        $this->line('Numbered / project.ctg collision-style emails:');
        $suspects = User::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) use ($extraPattern) {
                $q->whereRaw("email ~* 'project\\.ctg[0-9]*@'")
                    ->orWhereRaw("email ~* '[a-z0-9._%+-]+[0-9]+@'")
                    ->orWhere('email', 'ilike', 'project.ctg%@%');
                if (is_string($extraPattern) && $extraPattern !== '') {
                    $q->orWhere('email', 'ilike', $extraPattern);
                }
            })
            ->orderBy('email')
            ->get();

        if ($suspects->isEmpty()) {
            $this->line('  (none matched)');
        }

        foreach ($suspects as $user) {
            $this->reportUserDetail($user);
        }

        $this->newLine();
        $this->warn('Attribution note: If created_by / creation_source / audit rows are missing, source is UNKNOWN.');
        $this->warn('Do NOT claim operators manually typed numbered emails unless proven by audit + code path.');
        $this->warn('Recommendations only. Never hard-delete users/employees/reports from this command.');
        $this->line('For Abry-style linking (dry-run default):');
        $this->line('  php artisan employees:link-existing-user --email=project.ctg@alektraepc.com --name="Abry Boksh" --department=Engineering --designation="Jnr Engineer" --dob=2000-12-20 --joining-date=2026-01-05 --role=engineer');
        $this->line('Apply (explicit; do not run against production without approval):');
        $this->line('  php artisan employees:link-existing-user --email=project.ctg@alektraepc.com --name="Abry Boksh" --department=Engineering --designation="Jnr Engineer" --dob=2000-12-20 --joining-date=2026-01-05 --role=engineer --role-policy=single-primary --apply --confirm=YES');

        return self::SUCCESS;
    }

    protected function reportUserDetail(User $user): void
    {
        $user->loadMissing('roles');
        $linked = Employee::query()->where('user_id', $user->id)->first();

        $createdBy = $user->created_by ?? null;
        $creationSource = $user->creation_source ?: null;
        $correlationId = $user->creation_correlation_id ?: null;

        $audit = Schema::hasTable('audit_logs')
            ? AuditLog::query()
                ->where('auditable_type', User::class)
                ->where('auditable_id', $user->id)
                ->whereIn('event', [
                    'core.user.created_via_employee_onboarding',
                    'core.user.system_account_created',
                    'core.user.created',
                ])
                ->orderByDesc('id')
                ->first(['id', 'event', 'user_id', 'new_values', 'description', 'created_at'])
            : null;

        $auditSource = $audit?->event;
        $auditActor = $audit?->user_id;
        $auditValues = is_array($audit?->new_values) ? $audit->new_values : [];
        $auditCorrelation = $auditValues['correlation_id'] ?? null;

        $sourceProven = $creationSource ?: $auditSource;
        $sourceLabel = $sourceProven ?: 'UNKNOWN';
        $createdByLabel = $createdBy ?: ($auditActor ?: 'UNKNOWN');
        $correlationLabel = $correlationId ?: ($auditCorrelation ?: 'UNKNOWN');

        $conveyanceCount = Schema::hasTable('daily_conveyance_entries')
            ? (int) DB::table('daily_conveyance_entries')->where('user_id', $user->id)->count()
            : 0;
        $expenseCount = Schema::hasTable('project_expense_entries')
            ? (int) DB::table('project_expense_entries')->where('created_by', $user->id)->count()
            : 0;

        $roles = $user->roles->pluck('name')->implode(', ') ?: '(none)';

        $this->line(sprintf(
            '  - id=%d email=%s org=%d active=%s',
            $user->id,
            $user->email,
            $user->organization_id,
            $user->is_active ? 'yes' : 'no'
        ));
        $this->line(sprintf(
            '      created_by=%s creation_source=%s correlation_id=%s',
            $createdByLabel,
            $sourceLabel,
            $correlationLabel
        ));
        $this->line(sprintf(
            '      roles=[%s] employee_link=%s last_login=%s',
            $roles,
            $linked ? "{$linked->employee_code} (#{$linked->id})" : 'NONE',
            optional($user->last_login_at)?->toDateTimeString() ?: 'never'
        ));
        $this->line(sprintf(
            '      conveyance_entries=%d expense_entries_created_by=%d recommendation=%s',
            $conveyanceCount,
            $expenseCount,
            $linked
                ? 'Keep; investigate duplicate siblings only'
                : 'Do NOT auto-delete. Prefer link via employees:link-existing-user or deactivate after human review'
        ));
    }
}
