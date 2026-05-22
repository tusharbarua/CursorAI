<?php

namespace App\Modules\Projects\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetMeteringTracker extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'project_id', 'utility_provider', 'application_status',
        'application_submitted_at', 'survey_date', 'approval_date', 'inspection_date',
        'meter_installation_date', 'synchronization_date', 'final_approval_date',
        'documents_submitted', 'next_reminder_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'application_submitted_at' => 'date',
            'survey_date' => 'date',
            'approval_date' => 'date',
            'inspection_date' => 'date',
            'meter_installation_date' => 'date',
            'synchronization_date' => 'date',
            'final_approval_date' => 'date',
            'next_reminder_date' => 'date',
            'documents_submitted' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
