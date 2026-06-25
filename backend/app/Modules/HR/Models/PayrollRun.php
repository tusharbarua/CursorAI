<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollRun extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'payroll_period_id', 'run_number', 'month', 'year', 'pay_date',
        'status', 'total_gross', 'total_deductions', 'total_net',
        'processed_by', 'processed_at',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'month' => 'integer',
            'year' => 'integer',
            'pay_date' => 'date',
            'total_gross' => 'decimal:4',
            'total_deductions' => 'decimal:4',
            'total_net' => 'decimal:4',
            'processed_at' => 'datetime',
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

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }
}
