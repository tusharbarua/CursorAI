<?php

namespace App\Modules\Sales\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Rules\BdtCurrencyOnly;

class StoreInvoiceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'quotation_id' => ['nullable', 'exists:quotations,id'],
            'sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'quotation_template_id' => ['nullable', 'exists:quotation_templates,id'],
            'parent_invoice_id' => ['nullable', 'exists:invoices,id'],
            'invoice_type' => ['nullable', 'in:standard,progress,advance,final,credit_note,debit_note'],
            'billing_milestone' => ['nullable', 'string', 'max:50'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'payment_type' => ['nullable', 'in:full,partial,advance,installment'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_type' => ['nullable', 'in:standard,reduced,zero,exempt'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'ait_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', new BdtCurrencyOnly],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.billing_category' => ['nullable', 'string', 'max:30'],
            'lines.*.line_number' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
