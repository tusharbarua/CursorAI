<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreShiftRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'grace_period_minutes' => ['nullable', 'integer', 'min:0'],
            'half_day_threshold_hours' => ['nullable', 'numeric', 'min:0'],
            'working_hours' => ['nullable', 'numeric', 'min:0'],
            'weekly_off_days' => ['nullable', 'array'],
            'weekly_off_days.*' => ['integer', 'between:0,6'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
