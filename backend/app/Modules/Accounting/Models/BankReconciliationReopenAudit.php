<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliationReopenAudit extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'bank_reconciliation_id',
        'bank_account_id',
        'reopened_by',
        'reason',
        'reopened_at',
        'snapshot',
    ];

    protected function casts(): array
    {
        return [
            'reopened_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    public function bankReconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function reopenedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }
}
