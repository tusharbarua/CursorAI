<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_code', 'name', 'customer_id', 'lead_id', 'sales_order_id',
        'quotation_id', 'project_type', 'status', 'current_stage', 'stage_number', 'capacity_kw',
        'contract_value', 'vat_amount', 'budget_amount', 'material_cost', 'labor_cost',
        'misc_cost', 'actual_cost', 'retention_percent', 'retention_amount', 'payment_status',
        'start_date', 'target_completion_date', 'actual_completion_date', 'site_address',
        'district', 'upazila', 'latitude', 'longitude', 'grid_type', 'bpdb_division',
        'project_manager_id', 'site_supervisor_id', 'metadata', 'technical_specs',
        'engineering_notes', 'procurement_status', 'installation_progress', 'testing_progress',
        'commissioning_status', 'net_metering_status', 'delivery_status',
        'stage_template', 'sales_person_id', 'created_by', 'quotation_value',
        'projected_cost', 'projected_profit', 'projected_profit_margin_percent',
        'actual_bom_cost', 'completed_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'capacity_kw' => 'decimal:4',
            'start_date' => 'date',
            'target_completion_date' => 'date',
            'actual_completion_date' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'metadata' => 'array',
            'technical_specs' => 'array',
        ]);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    public function siteSupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'site_supervisor_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProjectStage::class)->orderBy('stage_number');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('sort_order');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(ProjectTeamMember::class);
    }

    public function netMeteringApplication(): HasOne
    {
        return $this->hasOne(NetMeteringApplication::class);
    }

    public function siteVisits(): HasMany
    {
        return $this->hasMany(SiteVisit::class);
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function boms(): HasMany
    {
        return $this->hasMany(\App\Modules\Solar\Models\ProjectBom::class);
    }

    public function materialDispatches(): HasMany
    {
        return $this->hasMany(ProjectMaterialDispatch::class);
    }

    public function stageLogs(): HasMany
    {
        return $this->hasMany(ProjectStageLog::class)->orderByDesc('created_at');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class);
    }

    public function expenseEntries(): HasMany
    {
        return $this->hasMany(ProjectExpenseEntry::class);
    }

    public function receivedEntries(): HasMany
    {
        return $this->hasMany(ProjectReceivedEntry::class);
    }

    public function progressEntries(): HasMany
    {
        return $this->hasMany(ProjectProgressEntry::class);
    }

    public function expenseNotes(): HasMany
    {
        return $this->hasMany(ProjectExpenseNote::class);
    }

    public function expenseReports(): HasMany
    {
        return $this->hasMany(ProjectExpenseReport::class);
    }

    public function siteReports(): HasMany
    {
        return $this->hasMany(ProjectSiteReport::class);
    }

    public function netMeteringTracker(): HasOne
    {
        return $this->hasOne(NetMeteringTracker::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(\App\Modules\Documents\Models\Document::class);
    }

    public function folders(): HasMany
    {
        return $this->hasMany(\App\Modules\Documents\Models\DocumentFolder::class);
    }

    public function mediaAlbums(): HasMany
    {
        return $this->hasMany(\App\Modules\Documents\Models\ProjectMediaAlbum::class);
    }

    public function documentChecklists(): HasMany
    {
        return $this->hasMany(\App\Modules\Documents\Models\ProjectDocumentChecklist::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ProjectActivityLog::class)->orderByDesc('created_at');
    }

    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function stageCount(): int
    {
        return $this->stage_template === 'execution' ? 11 : 15;
    }
}
