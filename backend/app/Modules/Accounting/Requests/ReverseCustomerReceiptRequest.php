<?php

namespace App\Modules\Accounting\Requests;

use App\Http\Requests\BaseFormRequest;

class ReverseCustomerReceiptRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'reversal_date' => ['nullable', 'date'],
        ];
    }
}
