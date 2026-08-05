<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeOnboardingService;
use App\Support\BooleanInput;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEmployeeRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = BooleanInput::normalizeFields($this->all(), ['is_active', 'onboard']);
        if ($normalized !== []) {
            $this->merge($normalized);
        }

        if (! $this->filled('account_mode')) {
            $this->merge(['account_mode' => EmployeeOnboardingService::ACCOUNT_NONE]);
        }

        // FormData may send roles as roles[0] or a single roles string.
        if ($this->has('roles') && is_string($this->input('roles'))) {
            $this->merge(['roles' => array_filter([$this->input('roles')])]);
        }
    }

    public function rules(): array
    {
        $accountMode = (string) $this->input('account_mode', EmployeeOnboardingService::ACCOUNT_NONE);

        return [
            'employee_code' => ['nullable', 'string', 'max:30'],
            'account_mode' => ['required', Rule::in([
                EmployeeOnboardingService::ACCOUNT_NONE,
                EmployeeOnboardingService::ACCOUNT_CREATE_LOGIN,
                EmployeeOnboardingService::ACCOUNT_LINK_EXISTING,
            ])],
            'user_id' => [
                Rule::requiredIf($accountMode === EmployeeOnboardingService::ACCOUNT_LINK_EXISTING),
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'roles' => [
                Rule::requiredIf($accountMode === EmployeeOnboardingService::ACCOUNT_CREATE_LOGIN),
                'nullable',
                'array',
                'min:1',
            ],
            'roles.*' => ['string', Rule::in(EmployeeOnboardingService::ASSIGNABLE_ROLES)],
            'password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'designation_id' => ['nullable', 'exists:designations,id'],
            'reporting_manager_id' => ['nullable', 'integer', 'exists:employees,id'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => [
                Rule::requiredIf($accountMode === EmployeeOnboardingService::ACCOUNT_CREATE_LOGIN),
                'nullable',
                'email',
                'max:255',
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:20'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'marital_status' => ['nullable', 'string', 'max:20'],
            'present_address' => ['nullable', 'string'],
            'permanent_address' => ['nullable', 'string'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
            'nid_number' => ['nullable', 'string', 'max:20'],
            'passport_number' => ['nullable', 'string', 'max:30'],
            'tin_number' => ['nullable', 'string', 'max:20'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_branch' => ['nullable', 'string', 'max:255'],
            'bank_routing_number' => ['nullable', 'string', 'max:30'],
            'join_date' => ['nullable', 'date'],
            'probation_end_date' => ['nullable', 'date'],
            'confirmation_date' => ['nullable', 'date'],
            'contract_end_date' => ['nullable', 'date'],
            'resign_date' => ['nullable', 'date'],
            'employment_type' => ['nullable', 'in:permanent,probation,contractual,part_time,intern,contract'],
            'employment_status' => ['nullable', 'in:active,on_leave,suspended,resigned,terminated'],
            'work_location' => ['nullable', 'string', 'max:255'],
            'branch_office' => ['nullable', 'string', 'max:255'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
            'house_rent' => ['nullable', 'numeric', 'min:0'],
            'medical_allowance' => ['nullable', 'numeric', 'min:0'],
            'transport_allowance' => ['nullable', 'numeric', 'min:0'],
            'mobile_allowance' => ['nullable', 'numeric', 'min:0'],
            'other_allowance' => ['nullable', 'numeric', 'min:0'],
            'gross_salary' => ['nullable', 'numeric', 'min:0'],
            'provident_fund' => ['nullable', 'numeric', 'min:0'],
            'tax_deduction' => ['nullable', 'numeric', 'min:0'],
            'other_deduction' => ['nullable', 'numeric', 'min:0'],
            'net_salary' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'onboard' => ['nullable', 'boolean'],
            'documents' => ['nullable', 'array'],
            'documents.*.document_type' => ['required_with:documents', 'string', 'max:50'],
            'documents.*.notes' => ['nullable', 'string'],
            'documents.*.file' => ['required_with:documents', 'file', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $departmentId = $this->input('department_id');
            $designationId = $this->input('designation_id');
            if ($departmentId && $designationId) {
                $validDesignation = Designation::query()
                    ->where('id', $designationId)
                    ->where('department_id', $departmentId)
                    ->exists();

                if (! $validDesignation) {
                    $validator->errors()->add('designation_id', 'Selected designation does not belong to the selected department.');
                }
            }

            $managerId = $this->input('reporting_manager_id');
            if ($managerId) {
                $orgId = (int) $this->user()->organization_id;
                $manager = Employee::query()
                    ->where('organization_id', $orgId)
                    ->whereKey((int) $managerId)
                    ->first();

                if (! $manager) {
                    $validator->errors()->add('reporting_manager_id', 'Reporting manager must be an employee in this organization.');
                } elseif (! $manager->is_active) {
                    $validator->errors()->add('reporting_manager_id', 'Reporting manager must be active.');
                }
            }
        });
    }
}
