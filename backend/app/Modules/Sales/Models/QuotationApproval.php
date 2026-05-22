<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationApproval extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'quotation_id', 'user_id', 'action', 'approval_level', 'comments',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
