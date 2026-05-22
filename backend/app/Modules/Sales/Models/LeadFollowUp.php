<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeadFollowUp extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'lead_id', 'user_id', 'type',
        'follow_up_at', 'next_follow_up_at', 'notes', 'outcome',
    ];

    protected function casts(): array
    {
        return [
            'follow_up_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
