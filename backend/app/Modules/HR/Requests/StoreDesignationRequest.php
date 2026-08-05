<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\HR\Models\Department;
use Illuminate\Validation\Validator;

class StoreDesignationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $departmentId = $this->input('department_id');
            if (! $departmentId) {
                return;
            }

            $ok = Department::query()
                ->where('organization_id', $this->user()->organization_id)
                ->whereKey((int) $departmentId)
                ->exists();

            if (! $ok) {
                $validator->errors()->add('department_id', 'Select a department from this organization.');
            }
        });
    }
}
