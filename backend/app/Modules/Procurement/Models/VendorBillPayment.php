<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorBillPayment extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'vendor_bill_id', 'supplier_id', 'payment_number',
        'receipt_number', 'payment_date', 'amount', 'is_advance',
        'allocated_from_advance', 'payment_method', 'reference_no',
        'bank_account_id', 'journal_entry_id', 'paid_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'payment_date' => 'date',
            'is_advance' => 'boolean',
            'allocated_from_advance' => 'boolean',
        ]);
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
