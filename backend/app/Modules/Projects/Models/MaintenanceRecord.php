<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaintenanceRecord extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'ticket_number', 'type',
        'scheduled_date', 'completed_date', 'status', 'issue_description',
        'resolution', 'cost', 'assigned_to',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'scheduled_date' => 'date',
            'completed_date' => 'date',
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
