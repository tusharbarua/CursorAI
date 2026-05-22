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

class VendorBill extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'bill_number', 'supplier_invoice_no', 'supplier_id',
        'purchase_order_id', 'goods_received_note_id', 'bill_date', 'due_date',
        'status', 'subtotal', 'vat_rate', 'vat_amount', 'vat_inclusive',
        'ait_amount', 'total_amount', 'paid_amount', 'balance_amount',
        'currency', 'journal_entry_id', 'created_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'bill_date' => 'date',
            'due_date' => 'date',
            'vat_rate' => 'decimal:4',
            'vat_inclusive' => 'boolean',
        ]);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceivedNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceivedNote::class);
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
        return $this->hasMany(VendorBillLine::class)->orderBy('line_number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(VendorBillPayment::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['posted', 'partial'], true)
            && (float) $this->balance_amount > 0;
    }

    public function daysOverdue(): int
    {
        if (! $this->due_date || ! $this->isOpen()) {
            return 0;
        }

        return max(0, now()->startOfDay()->diffInDays($this->due_date, false) * -1);
    }

    public function refreshStatus(): self
    {
        $paid = (float) $this->paid_amount;
        $total = (float) $this->total_amount;
        $balance = max(0, round($total - $paid, 4));

        if (in_array($this->status, ['draft', 'cancelled'], true)) {
            return $this;
        }

        if ($balance <= 0 && $paid > 0) {
            $status = 'paid';
        } elseif ($paid > 0 && $balance > 0) {
            $status = 'partial';
        } else {
            $status = 'posted';
        }

        $this->update([
            'status' => $status,
            'balance_amount' => $balance,
        ]);

        return $this;
    }
}
