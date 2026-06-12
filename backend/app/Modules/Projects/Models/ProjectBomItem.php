<?php

namespace App\Modules\Projects\Models;

use App\Modules\Inventory\Models\Product;
use App\Modules\Solar\Models\ProjectBom;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectBomItem extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'project_bom_id', 'product_id', 'line_number', 'description',
        'unit', 'required_quantity', 'reserved_quantity', 'delivered_quantity',
        'installed_quantity', 'unit_cost', 'procurement_category', 'remarks',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'required_quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'delivered_quantity' => 'decimal:4',
            'installed_quantity' => 'decimal:4',
        ]);
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(ProjectBom::class, 'project_bom_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
