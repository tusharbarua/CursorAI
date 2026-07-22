<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Procurement\Models\Supplier;
use App\Support\ProductSku;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            $product->sku = ProductSku::normalize($product->sku);
        });
    }

    protected $fillable = [
        'organization_id', 'category_id', 'sku', 'name', 'description', 'brand', 'model',
        'unit', 'pricing_method', 'standard_cost', 'selling_price', 'vat_rate', 'track_serial', 'track_batch',
        'reorder_level', 'minimum_stock', 'wattage', 'capacity', 'voltage', 'current_rating',
        'warranty_months', 'barcode', 'qr_code', 'tax_category', 'inventory_account_id',
        'default_supplier_id', 'is_active', 'specifications', 'image_path', 'datasheet_path',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'standard_cost' => 'decimal:4',
            'selling_price' => 'decimal:4',
            'vat_rate' => 'decimal:4',
            'reorder_level' => 'decimal:4',
            'minimum_stock' => 'decimal:4',
            'wattage' => 'decimal:4',
            'capacity' => 'decimal:4',
            'voltage' => 'decimal:4',
            'current_rating' => 'decimal:4',
            'track_serial' => 'boolean',
            'track_batch' => 'boolean',
            'is_active' => 'boolean',
            'specifications' => 'array',
        ]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function inventoryAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'inventory_account_id');
    }

    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id');
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }
}
