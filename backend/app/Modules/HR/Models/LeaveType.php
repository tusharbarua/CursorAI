<?php

namespace App\Modules\HR\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveType extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'name', 'code', 'annual_allocation', 'carry_forward_allowed',
        'max_carry_forward', 'is_paid', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'annual_allocation' => 'decimal:2',
            'max_carry_forward' => 'decimal:2',
            'carry_forward_allowed' => 'boolean',
            'is_paid' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $field ??= $this->getRouteKeyName();

        return static::query()
            ->withTrashed()
            ->where($field, $value)
            ->when(
                app()->bound('current_organization_id'),
                fn ($query) => $query->where('organization_id', app('current_organization_id'))
            )
            ->first();
    }

    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
