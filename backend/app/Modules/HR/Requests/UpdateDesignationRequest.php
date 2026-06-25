<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class UpdateDesignationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'nullable', 'string', 'max:30'],
            'department_id' => ['sometimes', 'nullable', 'exists:departments,id'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
