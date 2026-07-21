<?php

namespace App\Modules\Sales\Models;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditNoteLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    protected $fillable = [
        'organization_id', 'credit_note_id', 'invoice_line_id', 'product_id', 'warehouse_id',
        'line_number', 'quantity', 'unit_price', 'vat_rate', 'subtotal', 'vat_amount',
        'line_total', 'cogs_amount', 'stock_movement_id',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quantity' => 'decimal:4',
            'vat_rate' => 'decimal:4',
        ]);
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }
}
