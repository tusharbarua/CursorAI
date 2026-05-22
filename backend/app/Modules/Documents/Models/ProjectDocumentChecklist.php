<?php

namespace App\Modules\Documents\Models;

use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectDocumentChecklist extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'project_id', 'checklist_type', 'item_code', 'item_label',
        'is_required', 'status', 'document_id', 'expiry_date', 'submitted_at',
        'approved_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'expiry_date' => 'date',
            'submitted_at' => 'date',
            'approved_at' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
