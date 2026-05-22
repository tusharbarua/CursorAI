<?php

namespace App\Modules\Projects\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectMilestone extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'name', 'description', 'target_date',
        'completed_date', 'status', 'payment_percentage', 'payment_amount', 'sort_order',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'target_date' => 'date',
            'completed_date' => 'date',
            'payment_percentage' => 'decimal:4',
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'milestone_id');
    }
}
