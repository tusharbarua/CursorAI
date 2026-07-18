<?php

namespace App\Modules\Reporting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Support\DailyConveyanceAuthorization;

class SubmitDailyConveyanceReportRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return DailyConveyanceAuthorization::canSubmit($this->user());
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2026'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $year = (int) $this->input('year');
            $month = (int) $this->input('month');
            if (! DailyConveyanceAuthorization::isPeriodAllowed($year, $month)) {
                $validator->errors()->add('month', 'Conveyance reports cannot start before January 2026.');
            }
        });
    }
}
