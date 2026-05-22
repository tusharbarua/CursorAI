<?php

namespace App\Modules\Projects\Requests;

use App\Http\Requests\BaseFormRequest;

class UpdateProjectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'in:planning,active,on_hold,completed,cancelled'],
            'current_stage' => ['sometimes', 'string', 'max:50'],
            'stage_number' => ['sometimes', 'integer', 'min:1', 'max:15'],
            'capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'contract_value' => ['nullable', 'numeric', 'min:0'],
            'target_completion_date' => ['nullable', 'date'],
            'project_manager_id' => ['nullable', 'exists:users,id'],
        ];
    }
}
