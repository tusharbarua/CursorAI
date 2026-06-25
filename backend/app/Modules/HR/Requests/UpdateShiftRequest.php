<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class UpdateShiftRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'start_time' => ['sometimes', 'date_format:H:i'],
            'end_time' => ['sometimes', 'date_format:H:i'],
            'grace_period_minutes' => ['sometimes', 'integer', 'min:0'],
            'half_day_threshold_hours' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'working_hours' => ['sometimes', 'numeric', 'min:0'],
            'weekly_off_days' => ['sometimes', 'nullable', 'array'],
            'weekly_off_days.*' => ['integer', 'between:0,6'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
