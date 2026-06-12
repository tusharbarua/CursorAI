<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Modules\Solar\Models\ProjectBom;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectActivityLog extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'project_id', 'user_id', 'event_type', 'event_label',
        'metadata', 'project_stage_id', 'project_task_id', 'project_bom_id',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class, 'project_stage_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(ProjectBom::class, 'project_bom_id');
    }
}
