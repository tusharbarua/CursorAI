<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrderLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'purchase_order_id', 'warehouse_id', 'line_number',
        'product_id', 'description', 'quantity', 'received_quantity', 'unit',
        'expected_delivery_date', 'unit_price', 'discount_amount', 'vat_rate',
        'vat_amount', 'line_total', 'warranty_months', 'warranty_terms',
        'procurement_category', 'project_id',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'expected_delivery_date' => 'date',
            'vat_rate' => 'decimal:4',
        ]);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function remainingQuantity(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->received_quantity, 4));
    }
}
