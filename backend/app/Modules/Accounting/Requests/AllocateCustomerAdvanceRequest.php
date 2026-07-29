<?php

namespace App\Modules\Accounting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AllocateCustomerAdvanceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $orgId = (int) $this->user()?->organization_id;

        return [
            'invoice_id' => [
                'required',
                'integer',
                Rule::exists('invoices', 'id')->where('organization_id', $orgId),
            ],
            'amount' => ['required', 'numeric', 'gt:0'],
            'allocation_date' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'size:3', 'in:BDT'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'client_request_id' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $orgId = (int) $this->user()?->organization_id;
            /** @var InvoicePayment|null $advance */
            $advance = $this->route('payment');
            if (! $advance instanceof InvoicePayment) {
                $validator->errors()->add('payment', 'Advance not found.');

                return;
            }

            if ((int) $advance->organization_id !== $orgId) {
                $validator->errors()->add('payment', 'Advance not found for this organization.');

                return;
            }

            if ($advance->isReversed()) {
                $validator->errors()->add('payment', 'Cannot allocate a reversed receipt.');
            }

            if (! $advance->is_advance || $advance->allocated_from_advance) {
                $validator->errors()->add('payment', 'Only unapplied customer advances can be allocated.');
            }

            $invoice = Invoice::query()->find((int) $this->input('invoice_id'));
            if (! $invoice || (int) $invoice->organization_id !== $orgId) {
                $validator->errors()->add('invoice_id', 'Invoice not found for this organization.');

                return;
            }

            $advanceCustomerId = (int) ($advance->customer_id ?: $advance->invoice?->customer_id);
            if ($advanceCustomerId !== (int) $invoice->customer_id) {
                $validator->errors()->add('invoice_id', 'Advance customer must match the invoice customer.');
            }

            if ($invoice->status === 'draft' || empty($invoice->journal_entry_id)) {
                $validator->errors()->add('invoice_id', 'Advances can only be applied to posted invoices.');
            }

            if (in_array($invoice->status, ['cancelled', 'refunded'], true)) {
                $validator->errors()->add('invoice_id', 'Cannot allocate to a cancelled or refunded invoice.');
            }

            $amount = (float) $this->input('amount');
            $available = (float) ($advance->unallocated_amount ?? $advance->amount);
            if ($amount - $available > 0.0001) {
                $validator->errors()->add('amount', 'Allocation exceeds available advance balance.');
            }
            if ($amount - (float) $invoice->balance_amount > 0.0001) {
                $validator->errors()->add('amount', 'Allocation exceeds invoice outstanding balance.');
            }
        });
    }
}
