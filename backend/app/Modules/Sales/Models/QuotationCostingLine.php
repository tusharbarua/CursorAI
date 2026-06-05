<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationCostingLine extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;

    public const SOURCE_QUOTATION_LINE = 'quotation_line';

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'organization_id',
        'quotation_costing_id',
        'quotation_line_id',
        'sort_order',
        'item_name',
        'quantity',
        'unit',
        'unit_cost',
        'total_cost',
        'source',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'quantity' => 'decimal:4',
        ]);
    }

    public function costing(): BelongsTo
    {
        return $this->belongsTo(QuotationCosting::class, 'quotation_costing_id');
    }

    public function quotationLine(): BelongsTo
    {
        return $this->belongsTo(QuotationLine::class);
    }
}
