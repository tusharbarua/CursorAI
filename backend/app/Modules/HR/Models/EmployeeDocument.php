<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeDocument extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'employee_id', 'document_type', 'title',
        'original_file_name', 'stored_file_name',
        'file_path', 'mime_type', 'file_size', 'version',
        'issued_date', 'expiry_date', 'notes', 'uploaded_by', 'archived_by', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_date' => 'date',
            'expiry_date' => 'date',
            'archived_at' => 'datetime',
            'file_size' => 'integer',
            'version' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
