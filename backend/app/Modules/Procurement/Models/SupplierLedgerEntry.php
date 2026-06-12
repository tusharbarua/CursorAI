<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierLedgerEntry extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    public const ENTRY_PAYMENT_MADE = 'payment_made';

    public const ENTRY_SUPPLIER_DUE = 'supplier_due';

    public const ENTRY_ADVANCE_PAID = 'advance_paid';

    public const ENTRY_PO_APPROVED = 'po_approved';

    public const SOURCE_MANUAL = 'MANUAL';

    public const SOURCE_PO = 'PO';

    public const SOURCE_GRN = 'GRN';

    public const SOURCE_PAYMENT = 'PAYMENT';

    protected $fillable = [
        'organization_id',
        'supplier_id',
        'transaction_date',
        'entry_type',
        'source_type',
        'source_id',
        'reference',
        'description',
        'notes',
        'debit',
        'credit',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'transaction_date' => 'date',
        ]);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
