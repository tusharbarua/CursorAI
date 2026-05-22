<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupplierQuotation extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'quotation_number', 'rfq_id', 'purchase_request_id',
        'supplier_id', 'quotation_date', 'valid_until', 'delivery_days',
        'warranty_months', 'payment_terms_days', 'subtotal', 'vat_rate',
        'vat_amount', 'total_amount', 'vat_inclusive', 'recommendation_score',
        'status', 'is_selected', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quotation_date' => 'date',
            'valid_until' => 'date',
            'vat_rate' => 'decimal:4',
            'vat_inclusive' => 'boolean',
            'recommendation_score' => 'decimal:2',
            'is_selected' => 'boolean',
        ]);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierQuotationLine::class)->orderBy('line_number');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
