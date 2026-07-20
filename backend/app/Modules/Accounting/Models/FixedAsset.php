<?php

namespace App\Modules\Accounting\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FixedAsset extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'asset_code',
        'name',
        'category',
        'acquisition_date',
        'in_service_date',
        'acquisition_cost',
        'salvage_value',
        'useful_life_months',
        'depreciation_method',
        'accumulated_depreciation',
        'asset_account_id',
        'accum_dep_account_id',
        'dep_expense_account_id',
        'supplier_id',
        'vendor_bill_id',
        'project_id',
        'location',
        'currency',
        'exchange_rate',
        'status',
        'disposal_date',
        'disposal_proceeds',
        'disposal_gain_loss',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'in_service_date' => 'date',
            'disposal_date' => 'date',
            'acquisition_cost' => 'decimal:4',
            'salvage_value' => 'decimal:4',
            'accumulated_depreciation' => 'decimal:4',
            'disposal_proceeds' => 'decimal:4',
            'disposal_gain_loss' => 'decimal:4',
            'exchange_rate' => 'decimal:8',
        ];
    }

    public function bookValue(): float
    {
        return round((float) $this->acquisition_cost - (float) $this->accumulated_depreciation, 4);
    }

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'asset_account_id');
    }
}
