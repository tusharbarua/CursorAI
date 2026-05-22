<?php

namespace App\Modules\Procurement\Requests;

use App\Http\Requests\BaseFormRequest;

class RecordVendorPaymentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_date' => ['nullable', 'date'],
            'payment_method' => ['required', 'in:cash,bank_transfer,cheque,other'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'bank_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'is_advance' => ['nullable', 'boolean'],
            'allocated_from_advance' => ['nullable', 'boolean'],
        ];
    }
}
