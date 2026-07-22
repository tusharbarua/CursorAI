<?php

namespace App\Modules\Sales\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Rules\BdtCurrencyOnly;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $billingType = $this->input('invoice_billing_type', 'full');
        $isAdhoc = $billingType === 'adhoc';

        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'quotation_id' => [$isAdhoc ? 'nullable' : 'required', 'exists:quotations,id'],
            'sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'quotation_template_id' => ['nullable', 'exists:quotation_templates,id'],
            'parent_invoice_id' => ['nullable', 'exists:invoices,id'],
            'invoice_type' => ['nullable', 'in:standard,progress,advance,final,credit_note,debit_note'],
            'invoice_billing_type' => ['nullable', Rule::in(['full', 'partial', 'final', 'detailed', 'adhoc'])],
            'billing_milestone' => ['nullable', 'string', 'max:50'],
            'work_order_reference' => ['nullable', 'string', 'max:100'],
            'work_order_date' => ['nullable', 'date'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'payment_type' => ['nullable', 'in:full,partial,advance,installment'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_type' => ['nullable', 'in:standard,reduced,zero,exempt'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'vat_pricing_mode' => ['nullable', Rule::in(['exclusive', 'inclusive', 'zero'])],
            'vat_mode_override_reason' => ['nullable', 'string', 'max:1000'],
            'over_invoice_override_reason' => ['nullable', 'string', 'max:1000'],
            'ait_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', new BdtCurrencyOnly],
            'notes' => ['nullable', 'string'],
            'lines' => ['nullable', 'array', 'min:1'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.billing_category' => ['nullable', 'string', 'max:30'],
            'lines.*.line_number' => ['nullable', 'integer', 'min:1'],
            'lines.*.manual_amount_override' => ['nullable', 'boolean'],
            'lines.*.override_line_total' => ['nullable', 'numeric', 'min:0'],
            'lines.*.override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'quotation_id.required' => 'Select an approved quotation for this customer.',
            'work_order_date.date' => 'Work Order Date is invalid.',
            'lines.min' => 'Invoice must contain at least one line.',
        ];
    }
}
