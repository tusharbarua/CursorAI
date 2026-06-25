<?php

namespace App\Modules\HR\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryStructure extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'employee_id', 'effective_from', 'effective_to',
        'basic_salary', 'house_rent', 'medical_allowance', 'transport_allowance',
        'mobile_allowance', 'other_allowance', 'gross_salary',
        'provident_fund', 'tax_deduction', 'other_deduction', 'net_salary', 'is_active',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'basic_salary' => 'decimal:4',
            'house_rent' => 'decimal:4',
            'medical_allowance' => 'decimal:4',
            'transport_allowance' => 'decimal:4',
            'mobile_allowance' => 'decimal:4',
            'other_allowance' => 'decimal:4',
            'gross_salary' => 'decimal:4',
            'provident_fund' => 'decimal:4',
            'tax_deduction' => 'decimal:4',
            'other_deduction' => 'decimal:4',
            'net_salary' => 'decimal:4',
            'is_active' => 'boolean',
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
}
