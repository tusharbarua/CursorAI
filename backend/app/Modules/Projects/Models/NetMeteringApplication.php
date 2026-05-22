<?php

namespace App\Modules\Projects\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class NetMeteringApplication extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'application_number', 'status',
        'bpdb_division', 'pdb_zone', 'applied_capacity_kw', 'approved_capacity_kw',
        'submitted_date', 'approval_date', 'commissioning_date', 'meter_number',
        'documents_checklist', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'applied_capacity_kw' => 'decimal:4',
            'approved_capacity_kw' => 'decimal:4',
            'submitted_date' => 'date',
            'approval_date' => 'date',
            'commissioning_date' => 'date',
            'documents_checklist' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
