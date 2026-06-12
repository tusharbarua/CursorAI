<?php

namespace App\Modules\Projects\Models;

use App\Modules\Inventory\Models\Product;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectBomCostingItem extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'project_bom_costing_id', 'project_bom_item_id', 'product_id',
        'line_number', 'description', 'quantity', 'unit', 'unit_cost', 'total_cost',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), []);
    }

    public function costing(): BelongsTo
    {
        return $this->belongsTo(ProjectBomCosting::class, 'project_bom_costing_id');
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(ProjectBomItem::class, 'project_bom_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
