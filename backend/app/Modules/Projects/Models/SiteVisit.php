<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SiteVisit extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'project_id', 'visit_date', 'visit_type',
        'visited_by', 'findings', 'photos', 'status',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'photos' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'visited_by');
    }
}
