<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreAppraisalCycleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'year' => ['required', 'integer', 'min:2000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:draft,active,closed'],
        ];
    }
}
