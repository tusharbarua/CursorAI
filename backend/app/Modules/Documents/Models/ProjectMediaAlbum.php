<?php

namespace App\Modules\Documents\Models;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectMediaAlbum extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'album_type', 'title', 'description',
        'captured_date', 'latitude', 'longitude', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'captured_date' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProjectMediaAlbumItem::class)->orderBy('sort_order');
    }
}
