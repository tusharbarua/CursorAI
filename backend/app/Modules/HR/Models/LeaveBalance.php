<?php

namespace App\Modules\HR\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'employee_id', 'leave_type_id', 'year',
        'allocated', 'used', 'carried_forward', 'balance',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'allocated' => 'decimal:2',
            'used' => 'decimal:2',
            'carried_forward' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
