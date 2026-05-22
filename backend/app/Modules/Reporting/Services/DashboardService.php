<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Models\Organization;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        protected ?int $organizationId = null
    ) {
        $this->organizationId = $organizationId ?? (app()->bound('current_organization_id')
            ? (int) app('current_organization_id')
            : Organization::query()->value('id'));
    }

    public function overview(): array
    {
        $cacheKey = "dashboard:overview:{$this->organizationId}";

        return Cache::remember(
            $cacheKey,
            config('security.dashboard_cache_ttl', 300),
            fn () => [
                'kpis' => $this->kpis(),
                'charts' => [
                    'monthly_revenue' => $this->monthlyRevenue(),
                    'cash_flow' => $this->cashFlow(),
                    'project_progress' => $this->projectProgress(),
                ],
                'alerts' => $this->alerts(),
                'recent_activity' => $this->recentActivity(),
            ]
        );
    }

    public static function flushCache(int $organizationId): void
    {
        Cache::forget("dashboard:overview:{$organizationId}");
    }

    protected function kpis(): array
    {
        $orgId = $this->organizationId;

        $activeProjects = Project::query()
            ->where('organization_id', $orgId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->count();

        $pipelineValue = Project::query()
            ->where('organization_id', $orgId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->sum('contract_value');

        $customers = Customer::query()->where('organization_id', $orgId)->count();
        $leads = Lead::query()
            ->where('organization_id', $orgId)
            ->whereNull('converted_at')
            ->count();

        return [
            'revenue_mtd' => ['value' => 0, 'currency' => 'BDT', 'change_percent' => 0],
            'pending_payments' => ['value' => 0, 'currency' => 'BDT', 'count' => 0],
            'active_projects' => ['value' => $activeProjects],
            'pipeline_value' => ['value' => (float) $pipelineValue, 'currency' => 'BDT'],
            'customers' => ['value' => $customers],
            'open_leads' => ['value' => $leads],
            'low_stock_items' => ['value' => 0],
            'profit_margin_percent' => ['value' => 0],
        ];
    }

    protected function monthlyRevenue(): array
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $months[] = [
                'month' => $date->format('M Y'),
                'revenue' => 0,
                'target' => 0,
            ];
        }

        if (DB::getSchemaBuilder()->hasTable('invoices')) {
            $rows = DB::table('invoices')
                ->selectRaw("TO_CHAR(invoice_date, 'Mon YYYY') as month_label, SUM(total_amount) as revenue")
                ->where('organization_id', $this->organizationId)
                ->where('status', 'paid')
                ->where('invoice_date', '>=', now()->subMonths(6))
                ->groupByRaw("TO_CHAR(invoice_date, 'Mon YYYY'), DATE_TRUNC('month', invoice_date)")
                ->orderByRaw("DATE_TRUNC('month', invoice_date)")
                ->get();

            foreach ($months as &$m) {
                $match = $rows->firstWhere('month_label', $m['month']);
                if ($match) {
                    $m['revenue'] = (float) $match->revenue;
                }
            }
        }

        return $months;
    }

    protected function cashFlow(): array
    {
        return [
            ['label' => 'Inflow', 'value' => 0],
            ['label' => 'Outflow', 'value' => 0],
            ['label' => 'Net', 'value' => 0],
        ];
    }

    protected function projectProgress(): array
    {
        return Project::query()
            ->where('organization_id', $this->organizationId)
            ->select(['id', 'name', 'project_code', 'stage_number', 'current_stage', 'status', 'capacity_kw'])
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->project_code,
                'progress' => min(100, (float) (($p->stage_number ?? 1) / 15 * 100)),
                'stage' => $p->current_stage,
                'status' => $p->status,
                'capacity_kw' => (float) $p->capacity_kw,
            ])
            ->all();
    }

    protected function alerts(): array
    {
        $alerts = [];

        $lowStock = DB::table('stock_levels')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->where('stock_levels.organization_id', $this->organizationId)
            ->whereColumn('stock_levels.quantity', '<=', 'products.reorder_level')
            ->count();

        if ($lowStock > 0) {
            $alerts[] = [
                'type' => 'low_stock',
                'severity' => 'warning',
                'message' => "{$lowStock} product(s) below reorder level",
            ];
        }

        $dueProjects = Project::query()
            ->where('organization_id', $this->organizationId)
            ->where('target_completion_date', '<', now())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->count();

        if ($dueProjects > 0) {
            $alerts[] = [
                'type' => 'project_delay',
                'severity' => 'danger',
                'message' => "{$dueProjects} project(s) past expected completion",
            ];
        }

        return $alerts;
    }

    protected function recentActivity(): array
    {
        if (! DB::getSchemaBuilder()->hasTable('audit_logs')) {
            return [];
        }

        return DB::table('audit_logs')
            ->where('organization_id', $this->organizationId)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get(['event', 'description', 'module', 'created_at'])
            ->map(fn ($row) => [
                'description' => $row->description ?: $row->event,
                'module' => $row->module,
                'created_at' => $row->created_at,
            ])
            ->all();
    }
}
