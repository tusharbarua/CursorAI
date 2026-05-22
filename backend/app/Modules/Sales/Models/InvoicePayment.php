<?php

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvoicePayment extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'invoice_id', 'payment_number', 'receipt_number',
        'payment_date', 'amount', 'is_advance', 'allocated_from_advance',
        'payment_method', 'reference_no', 'bank_account_id', 'journal_entry_id',
        'notes', 'received_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'payment_date' => 'date',
            'is_advance' => 'boolean',
            'allocated_from_advance' => 'boolean',
        ]);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
