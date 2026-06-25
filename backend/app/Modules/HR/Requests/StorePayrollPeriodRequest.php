<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class StorePayrollPeriodRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'period_number' => ['nullable', 'string', 'max:30'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ];
    }
}
