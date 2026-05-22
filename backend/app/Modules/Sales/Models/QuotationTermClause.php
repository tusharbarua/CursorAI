<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationTermClause extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'quotation_terms_id', 'title', 'content', 'sort_order', 'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function terms(): BelongsTo
    {
        return $this->belongsTo(QuotationTerm::class, 'quotation_terms_id');
    }
}
