<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationItemGroup extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'quotation_id', 'name', 'sort_order',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class, 'group_id')->orderBy('sort_order')->orderBy('line_number');
    }
}
