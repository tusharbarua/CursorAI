<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'code', 'name', 'contact_person', 'email', 'phone',
        'tin_number', 'bin_number', 'address', 'product_categories', 'payment_terms',
        'payment_terms_days', 'bank_details', 'opening_balance', 'account_payable_id',
        'is_vat_registered', 'is_active', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'product_categories' => 'array',
            'bank_details' => 'array',
            'is_vat_registered' => 'boolean',
            'is_active' => 'boolean',
        ]);
    }

    public function accountPayable(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_payable_id');
    }

    public function vendorBills(): HasMany
    {
        return $this->hasMany(VendorBill::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(SupplierLedgerEntry::class);
    }
}
