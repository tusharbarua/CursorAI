<?php

namespace App\Modules\Sales\Models;

use App\Modules\Inventory\Models\Product;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvoiceLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'invoice_id', 'line_number', 'product_id',
        'description', 'quantity', 'unit', 'unit_price', 'discount_amount',
        'vat_rate', 'vat_amount', 'line_total', 'billing_category', 'sort_order',
        'manual_amount_override', 'calculated_line_total', 'override_line_total',
        'override_reason', 'override_by', 'override_at',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quantity' => 'decimal:4',
            'vat_rate' => 'decimal:4',
            'manual_amount_override' => 'boolean',
            'override_at' => 'datetime',
        ]);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
