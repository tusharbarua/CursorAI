<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentAllocation extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'source_type',
        'source_id',
        'target_type',
        'target_id',
        'allocated_amount',
        'reversed_amount',
        'allocation_date',
        'currency',
        'exchange_rate',
        'allocated_by',
        'reversed_at',
        'reversed_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'allocated_amount' => 'decimal:4',
            'reversed_amount' => 'decimal:4',
            'allocation_date' => 'date',
            'exchange_rate' => 'decimal:8',
            'reversed_at' => 'datetime',
        ];
    }

    public function source(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'source_type', 'source_id');
    }

    public function target(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'target_type', 'target_id');
    }

    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function openAmount(): float
    {
        return round((float) $this->allocated_amount - (float) $this->reversed_amount, 4);
    }
}
