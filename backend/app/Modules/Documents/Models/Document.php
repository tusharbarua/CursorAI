<?php

namespace App\Modules\Documents\Models;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectStage;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'folder_id', 'project_id', 'name', 'original_filename',
        'disk', 'path', 'mime_type', 'size_bytes', 'hash', 'current_version',
        'category', 'project_stage_id', 'drawing_status', 'revision_label',
        'documentable_type', 'documentable_id', 'link_type', 'link_id',
        'visibility', 'is_archived', 'download_count', 'search_text', 'metadata',
        'thumbnail_path', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'current_version' => 'integer',
            'download_count' => 'integer',
            'is_archived' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'folder_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function projectStage(): BelongsTo
    {
        return $this->belongsTo(ProjectStage::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->where('is_current', true);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(DocumentTag::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(DocumentComment::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(DocumentActivityLog::class);
    }

    public function projectDocument(): HasOne
    {
        return $this->hasOne(ProjectDocument::class);
    }
}
