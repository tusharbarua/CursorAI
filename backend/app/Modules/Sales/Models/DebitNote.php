<?php

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DebitNote extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'debit_note_number', 'invoice_id', 'customer_id',
        'debit_date', 'subtotal', 'vat_amount', 'total_amount', 'reason',
        'status', 'journal_entry_id', 'created_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'debit_date' => 'date',
        ]);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
