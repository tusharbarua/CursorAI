<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuotationTerm extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'name', 'category', 'is_default', 'intro', 'is_active', 'include_in_pdf',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'include_in_pdf' => 'boolean',
        ];
    }

    public function clauses(): HasMany
    {
        return $this->hasMany(QuotationTermClause::class, 'quotation_terms_id')->orderBy('sort_order');
    }
}
