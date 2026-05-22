<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'lead_number', 'customer_id', 'contact_name', 'email', 'phone',
        'source', 'stage', 'project_type', 'estimated_capacity_kw', 'estimated_value',
        'district', 'address', 'assigned_to', 'expected_close_date', 'notes',
        'converted_at', 'converted_project_id',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'estimated_capacity_kw' => 'decimal:4',
            'expected_close_date' => 'date',
            'converted_at' => 'datetime',
        ]);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(LeadFollowUp::class);
    }

    public function convertedProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'converted_project_id');
    }
}
