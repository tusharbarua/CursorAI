<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrderLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'sales_order_id', 'line_number', 'product_id',
        'description', 'quantity', 'unit', 'unit_price', 'vat_rate', 'vat_amount', 'line_total',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quantity' => 'decimal:4',
            'vat_rate' => 'decimal:4',
        ]);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }
}
