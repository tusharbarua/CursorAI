<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseReturn extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    public const SETTLEMENT_REDUCE_AP = 'reduce_ap';

    public const SETTLEMENT_SUPPLIER_CREDIT = 'supplier_credit';

    public const SETTLEMENT_REFUND = 'refund';

    protected $fillable = [
        'organization_id', 'return_number', 'vendor_bill_id', 'goods_received_note_id',
        'supplier_id', 'return_date', 'subtotal', 'vat_amount', 'total_amount',
        'settlement', 'reason', 'status', 'journal_entry_id', 'created_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'return_date' => 'date',
        ]);
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function goodsReceivedNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class)->orderBy('line_number');
    }
}
