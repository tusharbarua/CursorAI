<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectExpenseEntry extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    public const EXPENSE_TYPES = [
        'material', 'transport', 'accessories', 'manpower',
        'fooding', 'hotel', 'others',
    ];

    public const STATUSES = ['draft', 'submitted', 'verified', 'rejected'];

    protected $fillable = [
        'organization_id', 'project_id', 'entry_date', 'expense_type',
        'total_amount', 'remarks', 'status', 'created_by', 'updated_by',
        'verified_by', 'verified_at', 'rejection_reason', 'client_request_id', 'journal_entry_id',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'entry_date' => 'date',
            'verified_at' => 'datetime',
        ]);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ProjectExpenseLine::class, 'expense_entry_id')->orderBy('line_no');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectExpenseAttachment::class, 'expense_entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounting\Models\JournalEntry::class, 'journal_entry_id');
    }
}
