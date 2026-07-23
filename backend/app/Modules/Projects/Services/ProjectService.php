<?php

namespace App\Modules\Projects\Services;

use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\NetMeteringTracker;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpense;
use App\Modules\Projects\Models\ProjectStage;
use App\Modules\Projects\Models\ProjectStageLog;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Solar\Models\ProjectBom;
use App\Support\DocumentSequenceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectService
{
    public const STAGE_DEFINITIONS = [
        ['stage_code' => 'lead', 'stage_name' => 'Lead', 'stage_number' => 1, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'survey', 'stage_name' => 'Site Survey', 'stage_number' => 2, 'sla_days' => 5, 'requires_approval' => false],
        ['stage_code' => 'proposal', 'stage_name' => 'Proposal', 'stage_number' => 3, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'quotation', 'stage_name' => 'Quotation', 'stage_number' => 4, 'sla_days' => 10, 'requires_approval' => true],
        ['stage_code' => 'agreement', 'stage_name' => 'Agreement', 'stage_number' => 5, 'sla_days' => 7, 'requires_approval' => true],
        ['stage_code' => 'advance_payment', 'stage_name' => 'Advance Payment', 'stage_number' => 6, 'sla_days' => 14, 'requires_approval' => false],
        ['stage_code' => 'engineering', 'stage_name' => 'Engineering', 'stage_number' => 7, 'sla_days' => 14, 'requires_approval' => false],
        ['stage_code' => 'procurement', 'stage_name' => 'Procurement', 'stage_number' => 8, 'sla_days' => 21, 'requires_approval' => false],
        ['stage_code' => 'material_dispatch', 'stage_name' => 'Material Dispatch', 'stage_number' => 9, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'installation', 'stage_name' => 'Installation', 'stage_number' => 10, 'sla_days' => 14, 'requires_approval' => false],
        ['stage_code' => 'testing', 'stage_name' => 'Testing', 'stage_number' => 11, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'commissioning', 'stage_name' => 'Commissioning', 'stage_number' => 12, 'sla_days' => 7, 'requires_approval' => true],
        ['stage_code' => 'net_metering', 'stage_name' => 'Net Metering', 'stage_number' => 13, 'sla_days' => 30, 'requires_approval' => false],
        ['stage_code' => 'handover', 'stage_name' => 'Handover', 'stage_number' => 14, 'sla_days' => 7, 'requires_approval' => true],
        ['stage_code' => 'amc_warranty', 'stage_name' => 'AMC & Warranty', 'stage_number' => 15, 'sla_days' => null, 'requires_approval' => false],
    ];

    public const EXECUTION_STAGE_DEFINITIONS = [
        ['stage_code' => 'advance_collection', 'stage_name' => 'Advance Collection', 'stage_number' => 1, 'sla_days' => 14, 'requires_approval' => false],
        ['stage_code' => 'site_visit', 'stage_name' => 'Site Visit', 'stage_number' => 2, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'bom_preparation', 'stage_name' => 'BOM Preparation', 'stage_number' => 3, 'sla_days' => 10, 'requires_approval' => true],
        ['stage_code' => 'material_procurement', 'stage_name' => 'Material Procurement', 'stage_number' => 4, 'sla_days' => 21, 'requires_approval' => false],
        ['stage_code' => 'material_delivery', 'stage_name' => 'Material Delivery / Dispatch', 'stage_number' => 5, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'installation', 'stage_name' => 'Installation', 'stage_number' => 6, 'sla_days' => 14, 'requires_approval' => false],
        ['stage_code' => 'testing', 'stage_name' => 'Testing', 'stage_number' => 7, 'sla_days' => 7, 'requires_approval' => false],
        ['stage_code' => 'commissioning', 'stage_name' => 'Commissioning', 'stage_number' => 8, 'sla_days' => 7, 'requires_approval' => true],
        ['stage_code' => 'net_metering', 'stage_name' => 'Net Metering Application', 'stage_number' => 9, 'sla_days' => 30, 'requires_approval' => false],
        ['stage_code' => 'handover', 'stage_name' => 'Handover', 'stage_number' => 10, 'sla_days' => 7, 'requires_approval' => true],
        ['stage_code' => 'warranty_amc', 'stage_name' => 'Warranty / AMC', 'stage_number' => 11, 'sla_days' => null, 'requires_approval' => false],
    ];

    public function __construct(
        protected DocumentSequenceService $sequences,
        protected ProjectBomService $bomService,
        protected ProjectActivityLogService $activity
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function stageDefinitionsFor(Project $project): array
    {
        return $project->stage_template === 'execution'
            ? self::EXECUTION_STAGE_DEFINITIONS
            : self::STAGE_DEFINITIONS;
    }

    public function seedDefaultStages(Project $project, int $completedUpTo = 1, ?string $template = null): void
    {
        $template = $template ?? ($project->stage_template ?: 'legacy');
        $definitions = $template === 'execution' ? self::EXECUTION_STAGE_DEFINITIONS : self::STAGE_DEFINITIONS;
        $nextStageNumber = min($completedUpTo + 1, count($definitions));

        foreach ($definitions as $def) {
            $num = $def['stage_number'];
            $status = match (true) {
                $num <= $completedUpTo => 'approved',
                $num === $nextStageNumber => 'in_progress',
                default => 'pending',
            };

            ProjectStage::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'stage_code' => $def['stage_code'],
                'stage_name' => $def['stage_name'],
                'stage_number' => $def['stage_number'],
                'sla_days' => $def['sla_days'],
                'requires_approval' => $def['requires_approval'],
                'target_date' => $def['sla_days'] ? now()->addDays($def['sla_days'])->toDateString() : null,
                'status' => $status,
                'started_at' => $status !== 'pending' ? now() : null,
                'completed_at' => $status === 'approved' ? now() : null,
            ]);
        }

        $currentDef = collect($definitions)->firstWhere('stage_number', $nextStageNumber)
            ?? $definitions[count($definitions) - 1];

        $project->update([
            'current_stage' => $currentDef['stage_code'],
            'stage_number' => $currentDef['stage_number'],
            'stage_template' => $template,
        ]);
    }

    public function advanceStage(Project $project, int $userId, ?string $comments = null): Project
    {
        return DB::transaction(function () use ($project, $userId, $comments) {
            $definitions = $this->stageDefinitionsFor($project);
            $currentNumber = (int) $project->stage_number;

            if ($currentNumber >= count($definitions)) {
                throw new InvalidArgumentException('Project is already at the final stage.');
            }

            $currentStage = $project->stages()->where('stage_number', $currentNumber)->first();
            $fromStage = $project->current_stage;

            if ($currentStage) {
                $currentStage->update([
                    'status' => 'approved',
                    'completed_at' => now(),
                    'completed_by' => $userId,
                ]);
            }

            $nextNumber = $currentNumber + 1;
            $nextDef = collect($definitions)->firstWhere('stage_number', $nextNumber);

            $nextStage = $project->stages()->where('stage_number', $nextNumber)->first();
            $nextStage?->update([
                'status' => 'in_progress',
                'started_at' => now(),
            ]);

            $project->update([
                'current_stage' => $nextDef['stage_code'],
                'stage_number' => $nextNumber,
            ]);

            ProjectStageLog::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'project_stage_id' => $nextStage?->id,
                'from_stage' => $fromStage,
                'to_stage' => $nextDef['stage_code'],
                'user_id' => $userId,
                'comments' => $comments,
            ]);

            $this->refreshOperationalStatus($project->fresh());

            return $this->loadFull($project->fresh());
        });
    }

    public function loadFull(Project $project): Project
    {
        return $project->load([
            'customer', 'lead', 'quotation', 'quotation.costing', 'salesOrder', 'projectManager',
            'siteSupervisor', 'salesPerson', 'creator', 'completedByUser',
            'stages.completedByUser', 'stages.approvedByUser', 'stages.assignments.user',
            'stages.comments.user', 'stages.tasks.assignee', 'milestones',
            'tasks.assignee', 'tasks.stage', 'tasks.subtasks',
            'teamMembers.user', 'boms.lineItems.product', 'boms.approver', 'boms.creator', 'boms.costing.items',
            'materialDispatches.items.product', 'materialDispatches.warehouse',
            'stageLogs.user', 'expenses.creator', 'siteReports.engineer',
            'netMeteringTracker', 'netMeteringApplication', 'activityLogs.user',
        ]);
    }

    public function dashboard(int $orgId): array
    {
        $projects = Project::where('organization_id', $orgId)->get();

        $byStage = $projects->groupBy('current_stage')->map->count();
        $byStatus = $projects->groupBy('status')->map->count();

        $overdue = $projects->filter(function (Project $p) {
            return $p->target_completion_date
                && $p->target_completion_date->isPast()
                && ! in_array($p->status, ['completed', 'cancelled'], true);
        })->count();

        $activeCount = $projects->where('status', 'active')->count();
        $totalContractValue = $projects->sum('contract_value');

        $netMeteringDue = NetMeteringTracker::where('organization_id', $orgId)
            ->whereNotNull('next_reminder_date')
            ->where('next_reminder_date', '<=', now()->toDateString())
            ->whereNotIn('application_status', ['final_approved', 'rejected'])
            ->count();

        $recentActivity = ProjectStageLog::where('organization_id', $orgId)
            ->with(['project', 'user'])
            ->latest()
            ->limit(10)
            ->get();

        return [
            'summary' => [
                'total_projects' => $projects->count(),
                'active_projects' => $activeCount,
                'overdue_projects' => $overdue,
                'total_contract_value' => round((float) $totalContractValue, 4),
                'net_metering_reminders_due' => $netMeteringDue,
            ],
            'by_stage' => $byStage,
            'by_status' => $byStatus,
            'team_workload' => $this->teamWorkload($orgId),
            'recent_activity' => $recentActivity,
        ];
    }

    public function financialSummary(Project $project): array
    {
        $invoices = Invoice::where('project_id', $project->id)->get();
        $quotation = $project->quotation_id
            ? Quotation::find($project->quotation_id)
            : Quotation::where('converted_project_id', $project->id)->first();

        $purchaseOrders = PurchaseOrder::where('project_id', $project->id)->get();
        $grns = GoodsReceivedNote::where('project_id', $project->id)->get();
        $expensesTotal = (float) ProjectExpense::where('project_id', $project->id)->sum('amount');

        $postedInvoices = $invoices->filter(fn ($inv) => $inv->journal_entry_id !== null && $inv->status !== 'cancelled');
        $draftInvoices = $invoices->filter(fn ($inv) => $inv->journal_entry_id === null && $inv->status === 'draft');

        $invoicedTotal = (float) $postedInvoices->sum('total_amount');
        $draftInvoicedTotal = (float) $draftInvoices->sum('total_amount');
        $paidTotal = (float) $postedInvoices->sum('paid_amount');
        $outstanding = (float) $postedInvoices->sum('balance_amount');
        $poTotal = (float) $purchaseOrders
            ->whereIn('status', ['approved', 'sent', 'partial_received', 'received'])
            ->sum('total_amount');

        $contractValue = (float) $project->contract_value;
        if ($quotation) {
            $contractValue = app(\App\Modules\Sales\Services\QuotationBillingService::class)->contractValue($quotation);
        }
        $actualCost = (float) $project->actual_cost + $expensesTotal;
        $unbilled = round(max(0, $contractValue - $invoicedTotal), 4);

        return [
            'commercial' => [
                'approved_quotation_value' => $quotation ? (float) $quotation->total_amount : $contractValue,
                'sold_contract_value' => $contractValue,
                'previously_invoiced' => $invoicedTotal,
                'current_draft_invoices' => $draftInvoicedTotal,
                'unbilled_contract_value' => $unbilled,
                'completion_percent' => $contractValue > 0
                    ? round(min(100, ($invoicedTotal / $contractValue) * 100), 2)
                    : 0,
            ],
            'accounting' => [
                'posted_invoice_value' => $invoicedTotal,
                'accounts_receivable' => $outstanding,
                'amount_received' => $paidTotal,
                'customer_advance' => 0.0,
                'credit_notes' => 0.0,
                'balance_due' => $outstanding,
                'overdue_amount' => (float) $postedInvoices->where('status', 'overdue')->sum('balance_amount'),
            ],
            'contract_value' => $contractValue,
            'budget_amount' => (float) $project->budget_amount,
            'quotation_total' => $quotation ? (float) $quotation->total_amount : null,
            'invoiced_total' => $invoicedTotal,
            'draft_invoiced_total' => $draftInvoicedTotal,
            'unbilled_contract_value' => $unbilled,
            'paid_total' => $paidTotal,
            'outstanding' => $outstanding,
            'payment_status' => $project->payment_status,
            'retention_amount' => (float) $project->retention_amount,
            'purchase_orders_total' => $poTotal,
            'purchase_orders_count' => $purchaseOrders->count(),
            'grn_count' => $grns->count(),
            'material_cost' => (float) $project->material_cost,
            'labor_cost' => (float) $project->labor_cost,
            'misc_cost' => (float) $project->misc_cost,
            'expenses_total' => $expensesTotal,
            'actual_cost' => $actualCost,
            'profit' => round($contractValue - $actualCost, 4),
            'margin_percent' => $contractValue > 0
                ? round((($contractValue - $actualCost) / $contractValue) * 100, 2)
                : 0,
        ];
    }

    public function teamWorkload(int $orgId): array
    {
        $tasks = ProjectTask::where('organization_id', $orgId)
            ->whereNotIn('status', ['done', 'blocked'])
            ->with(['assignee', 'project'])
            ->get();

        return $tasks->groupBy('assigned_to')->map(function ($group, $userId) {
            $assignee = $group->first()->assignee;

            return [
                'user_id' => $userId ? (int) $userId : null,
                'user_name' => $assignee?->name,
                'open_tasks' => $group->count(),
                'overdue_tasks' => $group->filter(fn ($t) => $t->due_date && $t->due_date->isPast())->count(),
                'projects' => $group->pluck('project_id')->unique()->count(),
            ];
        })->values()->all();
    }

    public function createFromQuotation(Quotation $quotation, int $userId, array $overrides = []): Project
    {
        return DB::transaction(function () use ($quotation, $userId, $overrides) {
            $quotation->load(['lines.product', 'costing', 'creator']);

            $costing = $quotation->costing;
            $projectedCost = $costing ? (float) $costing->total_cost : 0.0;
            $quotationValue = (float) $quotation->total_amount;
            $projectedProfit = $costing ? (float) $costing->profit : ($quotationValue - $projectedCost);
            $projectedMargin = $costing
                ? (float) $costing->profit_margin_percent
                : ($quotationValue > 0 ? round(($projectedProfit / $quotationValue) * 100, 2) : 0);

            $project = Project::create([
                'organization_id' => $quotation->organization_id,
                'customer_id' => $quotation->customer_id,
                'lead_id' => $quotation->lead_id,
                'quotation_id' => $quotation->id,
                'project_code' => $overrides['project_code'] ?? $this->sequences->next(
                    $quotation->organization_id,
                    DocumentSequenceService::TYPE_PROJECT,
                    null,
                    User::query()->find($userId)
                ),
                'name' => $overrides['name'] ?? ($quotation->title ?? "Solar Project - {$quotation->quotation_number}"),
                'capacity_kw' => $overrides['capacity_kw'] ?? $quotation->capacity_kw,
                'contract_value' => $overrides['contract_value'] ?? $quotation->total_amount,
                'quotation_value' => $quotationValue,
                'projected_cost' => $projectedCost,
                'projected_profit' => $projectedProfit,
                'projected_profit_margin_percent' => $projectedMargin,
                'vat_amount' => $overrides['vat_amount'] ?? $quotation->vat_amount,
                'budget_amount' => $overrides['budget_amount'] ?? $quotation->total_amount,
                'project_type' => $overrides['project_type'] ?? 'on_grid',
                'site_address' => $overrides['site_address'] ?? $quotation->project_location ?? $quotation->customer?->site_address,
                'district' => $overrides['district'] ?? $quotation->customer?->district,
                'status' => 'active',
                'stage_template' => 'execution',
                'project_manager_id' => $overrides['project_manager_id'] ?? $userId,
                'sales_person_id' => $quotation->created_by,
                'created_by' => $quotation->created_by ?? $userId,
                'metadata' => [
                    'quotation_number' => $quotation->quotation_number,
                    'vat_mode' => [
                        'vat_enabled' => (bool) ($quotation->vat_enabled ?? true),
                        'vat_inclusive' => (bool) $quotation->vat_inclusive,
                        'vat_rate' => (float) $quotation->vat_rate,
                    ],
                    'contact_person' => $quotation->contact_person,
                    'guest_customer' => $quotation->is_guest_customer ? [
                        'name' => $quotation->guest_name,
                        'email' => $quotation->guest_email,
                        'phone' => $quotation->guest_phone,
                        'address' => $quotation->guest_address,
                    ] : null,
                ],
            ]);

            $this->seedDefaultStages($project, 0, 'execution');
            $this->createBomFromQuotation($quotation, $project, $userId);

            NetMeteringTracker::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'application_status' => 'not_started',
            ]);

            $this->activity->log(
                $project,
                'project_created',
                'Project created from quotation',
                $userId,
                ['quotation_number' => $quotation->quotation_number]
            );

            return $this->loadFull($project);
        });
    }

    public function createBomFromQuotation(Quotation $quotation, Project $project, int $userId): ProjectBom
    {
        $quotation->load('lines.product');

        $bom = ProjectBom::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'quotation_id' => $quotation->id,
            'version' => '1.0',
            'status' => 'draft',
            'created_by' => $userId,
        ]);

        $this->bomService->syncItemsFromQuotation($bom, $quotation);

        return $bom->fresh(['lineItems.product']);
    }

    public function refreshOperationalStatus(Project $project): Project
    {
        $stageCode = $project->current_stage;

        $procurementStatus = match (true) {
            in_array($stageCode, ['procurement', 'material_dispatch'], true) => 'in_progress',
            $project->stage_number > 8 => 'completed',
            default => $project->procurement_status ?? 'pending',
        };

        $deliveryStatus = match (true) {
            $stageCode === 'material_dispatch' => 'in_transit',
            $project->stage_number > 9 => 'delivered',
            default => $project->delivery_status ?? 'pending',
        };

        $netMeteringStatus = $project->netMeteringTracker?->application_status ?? 'not_started';
        $commissioningStatus = $project->stage_number >= 12 ? 'completed'
            : ($stageCode === 'commissioning' ? 'in_progress' : 'pending');

        $installationProgress = (int) ProjectTask::where('project_id', $project->id)
            ->where('status', '!=', 'cancelled')
            ->avg('progress_percent');

        $testingProgress = $stageCode === 'testing'
            ? max((int) $installationProgress, (int) $project->testing_progress)
            : ($project->stage_number > 11 ? 100 : (int) $project->testing_progress);

        $project->update([
            'procurement_status' => $procurementStatus,
            'delivery_status' => $deliveryStatus,
            'commissioning_status' => $commissioningStatus,
            'net_metering_status' => $netMeteringStatus,
            'installation_progress' => (int) round($installationProgress),
            'testing_progress' => $testingProgress,
        ]);

        return $project->fresh();
    }

    public function activityTimeline(Project $project): array
    {
        $stageLogs = ProjectStageLog::where('project_id', $project->id)
            ->with(['user', 'stage'])
            ->orderByDesc('created_at')
            ->get();

        $activityLogs = $project->activityLogs()
            ->with(['user', 'stage', 'task', 'bom'])
            ->orderByDesc('created_at')
            ->get();

        return $activityLogs->concat($stageLogs)->sortByDesc('created_at')->values()->all();
    }

    public function dashboardSummary(Project $project): array
    {
        $project->load(['stages.assignments.user', 'tasks.assignee', 'boms', 'teamMembers.user', 'quotation']);
        $stageCount = $project->stageCount();
        $approvedStages = $project->stages->where('status', 'approved')->count();
        $currentStage = $project->stages->firstWhere('stage_number', $project->stage_number);
        $pendingTasks = $project->tasks->whereNotIn('status', ['completed', 'cancelled', 'done']);
        $overdueTasks = $pendingTasks->filter(fn ($t) => $t->due_date && $t->due_date->isPast());
        $bom = $project->boms->first();

        return [
            'overall_progress_percent' => $stageCount > 0
                ? round(($approvedStages / $stageCount) * 100, 1)
                : 0,
            'current_stage' => $currentStage ? [
                'code' => $currentStage->stage_code,
                'name' => $currentStage->stage_name,
                'status' => $currentStage->status,
                'target_date' => $currentStage->target_date?->format('Y-m-d'),
            ] : null,
            'assigned_team' => $project->teamMembers->map(fn ($m) => [
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'role' => $m->role,
            ])->values(),
            'pending_tasks_count' => $pendingTasks->count(),
            'overdue_tasks_count' => $overdueTasks->count(),
            'overdue_tasks' => $overdueTasks->take(10)->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'due_date' => $t->due_date?->format('Y-m-d'),
                'assignee' => $t->assignee?->name,
            ])->values(),
            'bom_status' => $bom?->status,
            'procurement_status' => $project->procurement_status,
            'financial_summary' => $this->financialSummary($project),
            'profitability' => $this->profitabilityAnalysis($project),
        ];
    }

    public function profitabilityAnalysis(Project $project): array
    {
        $quotationValue = (float) ($project->quotation_value ?: $project->contract_value);
        $projectedCost = (float) $project->projected_cost;
        $projectedProfit = (float) ($project->projected_profit ?: ($quotationValue - $projectedCost));
        $projectedMargin = (float) $project->projected_profit_margin_percent;
        if ($projectedMargin <= 0 && $quotationValue > 0) {
            $projectedMargin = round(($projectedProfit / $quotationValue) * 100, 2);
        }

        $actualBomCost = (float) ($project->actual_bom_cost ?: $project->boms()->value('actual_cost') ?: 0);
        $actualProfit = $quotationValue - $actualBomCost;
        $actualMargin = $quotationValue > 0 ? round(($actualProfit / $quotationValue) * 100, 2) : 0;
        $costVariance = $actualBomCost - $projectedCost;
        $variancePercent = $projectedCost > 0 ? round(($costVariance / $projectedCost) * 100, 2) : 0;

        return [
            'quotation_value' => round($quotationValue, 4),
            'projected_cost' => round($projectedCost, 4),
            'projected_profit' => round($projectedProfit, 4),
            'projected_profit_margin_percent' => $projectedMargin,
            'actual_bom_cost' => round($actualBomCost, 4),
            'actual_profit' => round($actualProfit, 4),
            'actual_profit_margin_percent' => $actualMargin,
            'cost_variance' => round($costVariance, 4),
            'cost_variance_percent' => $variancePercent,
            'variance_status' => $actualBomCost > $projectedCost
                ? 'cost_overrun'
                : ($actualBomCost < $projectedCost && $actualBomCost > 0 ? 'cost_saving' : 'neutral'),
        ];
    }

    public function completeProject(Project $project, int $userId): Project
    {
        $definitions = $this->stageDefinitionsFor($project);
        $approvedCount = $project->stages()->where('status', 'approved')->count();

        if ($approvedCount < count($definitions)) {
            throw new InvalidArgumentException('All stages must be approved before completing the project.');
        }

        $project->update([
            'status' => 'completed',
            'actual_completion_date' => now()->toDateString(),
            'completed_by' => $userId,
        ]);

        $this->activity->log(
            $project,
            'project_completed',
            'Project marked as completed',
            $userId
        );

        return $this->loadFull($project->fresh());
    }
}
