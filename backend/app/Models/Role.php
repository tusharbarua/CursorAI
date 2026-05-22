<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    protected $fillable = [
        'name',
        'guard_name',
        'has_financial_access',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'has_financial_access' => 'boolean',
        ];
    }
}
