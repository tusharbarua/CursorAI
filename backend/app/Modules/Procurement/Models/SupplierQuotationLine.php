<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Inventory\Models\Product;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierQuotationLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'supplier_quotation_id', 'line_number', 'product_id',
        'description', 'quantity', 'unit', 'unit_price', 'vat_rate',
        'vat_amount', 'line_total',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'vat_rate' => 'decimal:4',
        ]);
    }

    public function supplierQuotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
