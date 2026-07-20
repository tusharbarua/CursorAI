<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BankReconciliation extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'bank_account_id',
        'statement_date',
        'statement_balance',
        'book_balance',
        'difference',
        'status',
        'reconciled_by',
        'reconciled_at',
        'reopened_at',
        'reopened_by',
        'reopen_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'statement_date' => 'date',
            'statement_balance' => 'decimal:4',
            'book_balance' => 'decimal:4',
            'difference' => 'decimal:4',
            'reconciled_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function reconciledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function reopenedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function reopenAudits(): HasMany
    {
        return $this->hasMany(BankReconciliationReopenAudit::class);
    }
}
