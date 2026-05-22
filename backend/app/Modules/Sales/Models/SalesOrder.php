<?php

namespace App\Modules\Sales\Models;

use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'order_number', 'customer_id', 'quotation_id', 'project_id',
        'order_date', 'expected_delivery_date', 'status', 'subtotal', 'discount_amount',
        'vat_rate', 'vat_amount', 'vat_type', 'total_amount', 'currency', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'vat_rate' => 'decimal:4',
        ]);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
    }
}
