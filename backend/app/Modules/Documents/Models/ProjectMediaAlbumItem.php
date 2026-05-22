<?php

namespace App\Modules\Documents\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMediaAlbumItem extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id', 'project_media_album_id', 'document_id', 'caption',
        'comparison_role', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function album(): BelongsTo
    {
        return $this->belongsTo(ProjectMediaAlbum::class, 'project_media_album_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
