<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationIssuedArchive extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'quotation_id',
        'revision_number',
        'verification_token',
        'issued_pdf_path',
        'issued_pdf_hash',
        'content_checksum',
        'issued_pdf_at',
        'superseded_at',
        'superseded_by_token',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'issued_pdf_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}
