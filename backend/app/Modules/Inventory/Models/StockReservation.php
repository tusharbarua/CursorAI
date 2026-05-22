<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'warehouse_id', 'product_id', 'quantity',
        'reference_type', 'reference_id', 'status', 'expires_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'expires_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
