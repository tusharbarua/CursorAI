<?php

namespace App\Modules\Sales\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuotationTemplate extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'name', 'is_default', 'logo_path', 'header_title', 'header_text',
        'office_address', 'phone_numbers', 'email', 'website', 'social_links',
        'footer_thank_you', 'bank_details', 'payment_instructions', 'signature_block',
        'seal_path', 'warranty_notes', 'disclaimer', 'styling', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'phone_numbers' => 'array',
            'social_links' => 'array',
            'bank_details' => 'array',
            'styling' => 'array',
        ];
    }
}
