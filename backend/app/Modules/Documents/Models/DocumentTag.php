<?php

namespace App\Modules\Documents\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentTag extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'document_id', 'tag',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
