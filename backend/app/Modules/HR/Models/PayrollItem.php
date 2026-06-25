<?php

namespace App\Modules\HR\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollItem extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'payroll_run_id', 'employee_id',
        'basic_salary', 'allowances', 'overtime', 'gross_pay',
        'tax_deduction', 'pf_deduction', 'other_deductions', 'net_pay',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'basic_salary' => 'decimal:4',
            'allowances' => 'decimal:4',
            'overtime' => 'decimal:4',
            'gross_pay' => 'decimal:4',
            'tax_deduction' => 'decimal:4',
            'pf_deduction' => 'decimal:4',
            'other_deductions' => 'decimal:4',
            'net_pay' => 'decimal:4',
        ]);
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payslip(): HasOne
    {
        return $this->hasOne(Payslip::class);
    }
}
