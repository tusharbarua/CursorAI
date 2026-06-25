<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreEmployeeKpiRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'appraisal_cycle_id' => ['required', 'exists:appraisal_cycles,id'],
            'employee_id' => ['required', 'exists:employees,id'],
            'kpi_name' => ['required', 'string', 'max:255'],
            'target_value' => ['nullable', 'numeric'],
            'actual_value' => ['nullable', 'numeric'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'score' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string'],
        ];
    }
}
