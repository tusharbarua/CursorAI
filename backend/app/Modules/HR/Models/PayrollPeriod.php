<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollPeriod extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'period_number', 'month', 'year',
        'start_date', 'end_date', 'status',
        'total_gross', 'total_deductions', 'total_net',
        'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'month' => 'integer',
            'year' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'total_gross' => 'decimal:4',
            'total_deductions' => 'decimal:4',
            'total_net' => 'decimal:4',
            'approved_at' => 'datetime',
        ]);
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

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payrollRuns(): HasMany
    {
        return $this->hasMany(PayrollRun::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }
}
