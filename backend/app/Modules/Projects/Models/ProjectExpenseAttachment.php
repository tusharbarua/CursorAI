<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectExpenseAttachment extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'expense_entry_id', 'received_entry_id',
        'file_path', 'original_file_name', 'mime_type', 'file_size', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['file_size' => 'integer'];
    }

    public function expenseEntry(): BelongsTo
    {
        return $this->belongsTo(ProjectExpenseEntry::class, 'expense_entry_id');
    }

    public function receivedEntry(): BelongsTo
    {
        return $this->belongsTo(ProjectReceivedEntry::class, 'received_entry_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
