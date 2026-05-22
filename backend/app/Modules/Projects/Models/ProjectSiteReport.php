<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectSiteReport extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'project_id', 'report_type', 'report_date', 'engineer_id',
        'progress_percent', 'notes', 'photos', 'checklist', 'weather',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'photos' => 'array',
            'checklist' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }
}
