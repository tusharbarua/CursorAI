<?php

namespace App\Modules\HR\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payslip extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'employee_id', 'payroll_period_id', 'payroll_run_id', 'payroll_item_id',
        'month', 'year', 'gross_salary', 'total_deduction', 'net_payable',
        'payment_status', 'pdf_path',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'month' => 'integer',
            'year' => 'integer',
            'gross_salary' => 'decimal:4',
            'total_deduction' => 'decimal:4',
            'net_payable' => 'decimal:4',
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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function payrollItem(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class);
    }
}
