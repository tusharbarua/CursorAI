<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class UpdateDepartmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'string', 'max:20'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'parent_id' => ['sometimes', 'nullable', 'exists:departments,id'],
            'head_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
