<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryPayment extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'payslip_id', 'employee_id', 'amount',
        'payment_date', 'payment_method', 'reference_number', 'notes', 'paid_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'amount' => 'decimal:4',
            'payment_date' => 'date',
        ]);
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
