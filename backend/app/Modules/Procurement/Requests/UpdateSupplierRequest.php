<?php

namespace App\Modules\Procurement\Requests;

use App\Http\Requests\BaseFormRequest;

class UpdateSupplierRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'string', 'max:30'],
            'name' => ['sometimes', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'tin_number' => ['nullable', 'string', 'max:20'],
            'bin_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'product_categories' => ['nullable', 'array'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'bank_details' => ['nullable', 'array'],
            'opening_balance' => ['nullable', 'numeric'],
            'account_payable_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'is_vat_registered' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive,blocked'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
