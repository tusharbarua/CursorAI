<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectReceivedEntry extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    public const MEDIA = ['cash', 'bkash', 'bank', 'cheque', 'old_balance', 'other'];

    protected $fillable = [
        'organization_id', 'project_id', 'entry_date', 'amount', 'medium',
        'reference_no', 'remarks', 'created_by', 'updated_by', 'client_request_id',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'entry_date' => 'date',
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectExpenseAttachment::class, 'received_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
