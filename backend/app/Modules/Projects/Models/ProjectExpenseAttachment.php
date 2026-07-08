<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectExpenseAttachment extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'expense_entry_id', 'expense_line_id',
        'received_entry_id', 'file_path', 'stored_file_name', 'original_file_name',
        'mime_type', 'file_size', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['file_size' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function expenseEntry(): BelongsTo
    {
        return $this->belongsTo(ProjectExpenseEntry::class, 'expense_entry_id');
    }

    public function expenseLine(): BelongsTo
    {
        return $this->belongsTo(ProjectExpenseLine::class, 'expense_line_id');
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
