<?php

namespace App\Modules\Projects\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InstallationCertificate extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'certificate_number',
        'status',
        'customer_name',
        'customer_address',
        'pv_module_size_wp',
        'pv_module_count',
        'module_model_number',
        'inverter_model_number',
        'installed_dc_capacity_wp',
        'inverter_ac_capacity_kw',
        'inverter_count',
        'total_ac_capacity_kw',
        'installation_date',
        'latitude',
        'longitude',
        'project_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'pv_module_size_wp' => 'decimal:4',
            'pv_module_count' => 'integer',
            'installed_dc_capacity_wp' => 'decimal:4',
            'inverter_ac_capacity_kw' => 'decimal:4',
            'inverter_count' => 'integer',
            'total_ac_capacity_kw' => 'decimal:4',
            'installation_date' => 'date',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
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

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
