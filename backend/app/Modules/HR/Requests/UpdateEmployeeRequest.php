<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Models\Employee;
use App\Support\BooleanInput;
use Illuminate\Validation\Validator;

class UpdateEmployeeRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = BooleanInput::normalizeFields($this->all(), ['is_active', 'onboard']);
        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    public function rules(): array
    {
        return [
            'employee_code' => ['sometimes', 'string', 'max:30'],
            'user_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'department_id' => ['sometimes', 'nullable', 'exists:departments,id'],
            'designation_id' => ['sometimes', 'nullable', 'exists:designations,id'],
            'reporting_manager_id' => ['sometimes', 'nullable', 'integer', 'exists:employees,id'],
            'first_name' => ['sometimes', 'string', 'max:255'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'photo' => ['sometimes', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'date_of_birth' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:20'],
            'blood_group' => ['sometimes', 'nullable', 'string', 'max:10'],
            'marital_status' => ['sometimes', 'nullable', 'string', 'max:20'],
            'present_address' => ['sometimes', 'nullable', 'string'],
            'permanent_address' => ['sometimes', 'nullable', 'string'],
            'emergency_contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'nid_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'passport_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'tin_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_account_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'bank_branch' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_routing_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'join_date' => ['sometimes', 'nullable', 'date'],
            'probation_end_date' => ['sometimes', 'nullable', 'date'],
            'confirmation_date' => ['sometimes', 'nullable', 'date'],
            'contract_end_date' => ['sometimes', 'nullable', 'date'],
            'resign_date' => ['sometimes', 'nullable', 'date'],
            'employment_type' => ['sometimes', 'nullable', 'in:permanent,probation,contractual,part_time,intern,contract'],
            'employment_status' => ['sometimes', 'nullable', 'in:active,on_leave,suspended,resigned,terminated'],
            'work_location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_office' => ['sometimes', 'nullable', 'string', 'max:255'],
            'basic_salary' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'house_rent' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'medical_allowance' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'transport_allowance' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'mobile_allowance' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'other_allowance' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'gross_salary' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'provident_fund' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'tax_deduction' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'other_deduction' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'net_salary' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'onboard' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $departmentId = $this->input('department_id') ?? $this->route('employee')?->department_id;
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

            if (! $this->exists('reporting_manager_id')) {
                return;
            }

            $managerId = $this->input('reporting_manager_id');
            if ($managerId === null || $managerId === '') {
                return;
            }

            /** @var Employee|null $employee */
            $employee = $this->route('employee');
            $orgId = (int) $this->user()->organization_id;
            $managerId = (int) $managerId;

            if ($employee && $managerId === (int) $employee->id) {
                $validator->errors()->add('reporting_manager_id', 'An employee cannot be their own reporting manager.');

                return;
            }

            $manager = Employee::query()
                ->where('organization_id', $orgId)
                ->whereKey($managerId)
                ->first();

            if (! $manager) {
                $validator->errors()->add('reporting_manager_id', 'Reporting manager must be an employee in this organization.');

                return;
            }

            if (! $manager->is_active) {
                $validator->errors()->add('reporting_manager_id', 'Reporting manager must be active.');

                return;
            }

            if ($employee && $this->wouldCreateManagerCycle($employee, $managerId)) {
                $validator->errors()->add('reporting_manager_id', 'Selected reporting manager would create a circular reporting chain.');
            }
        });
    }

    protected function wouldCreateManagerCycle(Employee $employee, int $managerId): bool
    {
        $seen = [(int) $employee->id];
        $currentId = $managerId;
        $guard = 0;

        while ($currentId && $guard < 50) {
            if (in_array($currentId, $seen, true)) {
                return true;
            }
            $seen[] = $currentId;
            $currentId = (int) (Employee::query()->whereKey($currentId)->value('reporting_manager_id') ?? 0);
            $guard++;
        }

        return false;
    }
}
