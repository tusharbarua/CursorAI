<?php

namespace App\Modules\Solar\Models;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBomItem;
use App\Modules\Sales\Models\Quotation;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectBom extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'quotation_id', 'bom_template_id', 'version',
        'status', 'items', 'estimated_cost', 'actual_cost', 'created_by', 'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'items' => 'array',
            'approved_at' => 'datetime',
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(BomTemplate::class, 'bom_template_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(ProjectBomItem::class, 'project_bom_id')->orderBy('line_number');
    }
}
