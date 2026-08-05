<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use App\Support\HrAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class EmployeeResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canViewSensitive = HrAuthorization::canViewSensitive($user);
        $canViewPersonal = $canViewSensitive || HrAuthorization::canViewOwnEmployee($user, $this->resource);

        $data = [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'photo_path' => $this->photo_path,
            'photo_url' => $this->photo_path
                ? URL::temporarySignedRoute('hr.employee-photo.signed', now()->addMinutes(30), ['employee' => $this->id])
                : null,
            'email' => $this->email,
            'phone' => $this->phone,
            'date_of_birth' => $canViewPersonal ? $this->date_of_birth?->format('Y-m-d') : null,
            'gender' => $this->gender,
            'blood_group' => $this->blood_group,
            'marital_status' => $this->marital_status,
            'present_address' => $canViewPersonal ? $this->present_address : null,
            'permanent_address' => $canViewPersonal ? $this->permanent_address : null,
            'emergency_contact_name' => $canViewPersonal ? $this->emergency_contact_name : null,
            'emergency_contact_phone' => $canViewPersonal ? $this->emergency_contact_phone : null,
            'department_id' => $this->department_id,
            'department' => new DepartmentResource($this->whenLoaded('department')),
            'designation_id' => $this->designation_id,
            'designation' => new DesignationResource($this->whenLoaded('designationRelation')),
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', function () {
                if (! $this->user) {
                    return null;
                }

                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                    'is_active' => $this->user->is_active,
                    'roles' => $this->user->relationLoaded('roles')
                        ? $this->user->roles->pluck('name')->values()->all()
                        : null,
                ];
            }),
            'reporting_manager_id' => $this->reporting_manager_id,
            'reporting_manager' => new self($this->whenLoaded('reportingManager')),
            'join_date' => $this->join_date?->format('Y-m-d'),
            'probation_end_date' => $this->probation_end_date?->format('Y-m-d'),
            'confirmation_date' => $this->confirmation_date?->format('Y-m-d'),
            'contract_end_date' => $this->contract_end_date?->format('Y-m-d'),
            'resign_date' => $this->resign_date?->format('Y-m-d'),
            'employment_type' => $this->employment_type,
            'employment_status' => $this->employment_status,
            'work_location' => $this->work_location,
            'branch_office' => $this->branch_office,
            'is_active' => $this->is_active,
            'can_view_sensitive' => $canViewSensitive,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if ($canViewSensitive) {
            $data['nid_number'] = $this->nid_number;
            $data['passport_number'] = $this->passport_number;
            $data['tin_number'] = $this->tin_number;
            $data['bank_name'] = $this->bank_name;
            $data['bank_account_number'] = $this->bank_account_number;
            $data['bank_branch'] = $this->bank_branch;
            $data['bank_routing_number'] = $this->bank_routing_number;
            $data['salary'] = [
                'basic_salary' => (float) $this->basic_salary,
                'house_rent' => (float) $this->house_rent,
                'medical_allowance' => (float) $this->medical_allowance,
                'transport_allowance' => (float) $this->transport_allowance,
                'mobile_allowance' => (float) $this->mobile_allowance,
                'other_allowance' => (float) $this->other_allowance,
                'gross_salary' => (float) $this->gross_salary,
                'provident_fund' => (float) $this->provident_fund,
                'tax_deduction' => (float) $this->tax_deduction,
                'other_deduction' => (float) $this->other_deduction,
                'net_salary' => (float) $this->net_salary,
            ];
        }

        return $data;
    }
}
