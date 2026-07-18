<?php

namespace App\Modules\Reporting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Support\DailyConveyanceAuthorization;

class RejectDailyConveyanceReportRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return DailyConveyanceAuthorization::canReject($this->user());
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
