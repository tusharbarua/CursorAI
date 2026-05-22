<?php

namespace App\Modules\Core\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Setting extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'group', 'key', 'value', 'type', 'is_public',
    ];

    protected function casts(): array
    {
        return ['is_public' => 'boolean'];
    }
}
