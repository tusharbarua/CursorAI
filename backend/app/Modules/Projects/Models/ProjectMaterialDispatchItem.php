<?php

namespace App\Modules\Projects\Models;

use App\Modules\Inventory\Models\Product;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMaterialDispatchItem extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'project_material_dispatch_id', 'project_bom_item_id',
        'product_id', 'quantity', 'quantity_damaged', 'quantity_installed',
        'serial_number', 'batch_number',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'quantity_damaged' => 'decimal:4',
            'quantity_installed' => 'decimal:4',
        ];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(ProjectMaterialDispatch::class, 'project_material_dispatch_id');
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
