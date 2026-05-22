<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'legal_name', 'tin_number', 'bin_number', 'trade_license',
        'email', 'phone', 'address', 'city', 'district', 'country', 'currency',
        'default_vat_rate', 'logo_path', 'timezone', 'locale', 'is_active', 'metadata',
        'storage_quota_bytes', 'storage_used_bytes',
    ];

    protected function casts(): array
    {
        return [
            'default_vat_rate' => 'decimal:4',
            'is_active' => 'boolean',
            'metadata' => 'array',
            'storage_quota_bytes' => 'integer',
            'storage_used_bytes' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function financialYears(): HasMany
    {
        return $this->hasMany(FinancialYear::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class);
    }
}
