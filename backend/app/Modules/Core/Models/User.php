<?php

namespace App\Modules\Core\Models;

use App\Modules\HR\Models\Employee;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use BelongsToOrganization;
    use HasApiTokens;
    use HasRoles;
    use LogsActivity;
    use Notifiable;
    use SoftDeletes;

    /** Spatie permissions are registered on the web guard (Sanctum API tokens). */
    protected $guard_name = 'web';

    protected $fillable = [
        'organization_id', 'employee_code', 'name', 'email', 'phone', 'designation', 'department', 'password',
        'avatar_path', 'locale', 'timezone', 'is_active', 'has_financial_access',
        'is_system_account', 'must_change_password', 'system_account_reason', 'password_set_at',
        'created_by', 'creation_source', 'creation_correlation_id',
        'last_login_at', 'last_login_ip',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'has_financial_access' => 'boolean',
            'is_system_account' => 'boolean',
            'must_change_password' => 'boolean',
            'password_set_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'designation', 'department', 'is_active', 'has_financial_access', 'is_system_account', 'must_change_password'])
            ->logOnlyDirty();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
