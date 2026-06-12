<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Modules\Solar\Models\ProjectBom;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectBomCosting extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'project_id', 'project_bom_id', 'total_cost', 'status',
        'finalized_by', 'finalized_at',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'finalized_at' => 'datetime',
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(ProjectBom::class, 'project_bom_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProjectBomCostingItem::class)->orderBy('line_number');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}
