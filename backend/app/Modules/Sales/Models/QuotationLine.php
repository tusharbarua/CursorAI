<?php

namespace App\Modules\Sales\Models;

use App\Modules\Inventory\Models\Product;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuotationLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'quotation_id', 'group_id', 'line_number', 'sort_order',
        'item_type', 'product_id', 'description', 'specifications', 'is_optional', 'image_path',
        'quantity', 'unit', 'unit_price', 'discount_amount', 'vat_rate', 'vat_amount', 'line_total',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quantity' => 'decimal:4',
            'vat_rate' => 'decimal:4',
            'specifications' => 'array',
            'is_optional' => 'boolean',
        ]);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(QuotationItemGroup::class, 'group_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
