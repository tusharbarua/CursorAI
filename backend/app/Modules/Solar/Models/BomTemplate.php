<?php

namespace App\Modules\Solar\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BomTemplate extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'code', 'name', 'project_type',
        'capacity_kw_min', 'capacity_kw_max', 'items', 'estimated_cost', 'is_active',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'capacity_kw_min' => 'decimal:4',
            'capacity_kw_max' => 'decimal:4',
            'items' => 'array',
            'is_active' => 'boolean',
        ]);
    }
}
