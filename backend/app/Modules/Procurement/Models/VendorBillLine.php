<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Inventory\Models\Product;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorBillLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'vendor_bill_id', 'grn_item_id', 'line_type', 'product_id',
        'line_number', 'description', 'quantity', 'unit', 'unit_price',
        'vat_rate', 'vat_amount', 'line_total',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'vat_rate' => 'decimal:4',
        ]);
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function grnItem(): BelongsTo
    {
        return $this->belongsTo(GrnItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
