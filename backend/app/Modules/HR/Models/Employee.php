<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use App\Traits\HasMoneyAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use BelongsToOrganization;
    use HasMoneyAttributes;
    use SoftDeletes;

    protected $fillable = [
        'organization_id', 'user_id', 'department_id', 'designation_id', 'reporting_manager_id',
        'employee_code', 'first_name', 'last_name', 'email', 'phone', 'photo_path', 'photo_mime_type', 'photo_size',
        'date_of_birth', 'gender', 'blood_group', 'marital_status',
        'present_address', 'permanent_address', 'emergency_contact_name', 'emergency_contact_phone',
        'nid_number', 'passport_number', 'tin_number',
        'bank_name', 'bank_account_number', 'bank_branch', 'bank_routing_number',
        'designation', 'join_date', 'probation_end_date', 'confirmation_date', 'contract_end_date', 'resign_date',
        'employment_type', 'employment_status', 'work_location', 'branch_office',
        'basic_salary', 'house_rent', 'medical_allowance', 'transport_allowance',
        'mobile_allowance', 'other_allowance', 'gross_salary',
        'provident_fund', 'tax_deduction', 'other_deduction', 'net_salary',
        'is_active', 'deleted_by', 'onboarding_idempotency_key',
    ];

    protected function casts(): array
    {
        return array_merge($this->moneyCasts(), [
            'date_of_birth' => 'date',
            'join_date' => 'date',
            'probation_end_date' => 'date',
            'confirmation_date' => 'date',
            'contract_end_date' => 'date',
            'resign_date' => 'date',
            'basic_salary' => 'decimal:4',
            'house_rent' => 'decimal:4',
            'medical_allowance' => 'decimal:4',
            'transport_allowance' => 'decimal:4',
            'mobile_allowance' => 'decimal:4',
            'other_allowance' => 'decimal:4',
            'gross_salary' => 'decimal:4',
            'provident_fund' => 'decimal:4',
            'tax_deduction' => 'decimal:4',
            'other_deduction' => 'decimal:4',
            'net_salary' => 'decimal:4',
            'is_active' => 'boolean',
            'photo_size' => 'integer',
        ]);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $field ??= $this->getRouteKeyName();

        return static::query()
            ->withTrashed()
            ->where($field, $value)
            ->when(
                app()->bound('current_organization_id'),
                fn ($query) => $query->where('organization_id', app('current_organization_id'))
            )
            ->first();
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . ($this->last_name ?? ''));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designationRelation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reporting_manager_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function lifecycleEvents(): HasMany
    {
        return $this->hasMany(EmployeeLifecycleEvent::class);
    }

    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(EmployeeShiftAssignment::class);
    }

    public function salaryStructures(): HasMany
    {
        return $this->hasMany(SalaryStructure::class);
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(EmployeeKpi::class);
    }
}
