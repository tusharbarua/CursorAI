<?php

namespace App\Modules\Procurement\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\Procurement\Models\SupplierLedgerEntry;
use Illuminate\Validation\Rule;

class UpdateSupplierLedgerEntryRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'transaction_date' => ['sometimes', 'required', 'date'],
            'entry_type' => [
                'sometimes',
                'required',
                Rule::in([
                    SupplierLedgerEntry::ENTRY_PAYMENT_MADE,
                    SupplierLedgerEntry::ENTRY_SUPPLIER_DUE,
                    SupplierLedgerEntry::ENTRY_ADVANCE_PAID,
                ]),
            ],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
