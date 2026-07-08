<?php

namespace App\Modules\Projects\Models;

use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectExpenseLine extends Model
{
    use HasMoneyAttributes;

    protected $fillable = [
        'expense_entry_id', 'line_no', 'person_name', 'description', 'amount',
    ];

    protected function casts(): array
    {
        return $this->moneyCasts();
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ProjectExpenseEntry::class, 'expense_entry_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectExpenseAttachment::class, 'expense_line_id');
    }
}
