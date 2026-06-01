<?php

namespace App\Modules\Procurement\Requests;

use App\Http\Requests\BaseFormRequest;

class StorePurchaseOrderRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'purchase_request_id' => ['nullable', 'exists:purchase_requests,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'rfq_id' => ['nullable', 'exists:rfqs,id'],
            'supplier_quotation_id' => ['nullable', 'exists:supplier_quotations,id'],
            'warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'quotation_template_id' => ['nullable', 'exists:quotation_templates,id'],
            'order_date' => ['required', 'date'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_type' => ['nullable', 'in:standard,reduced,zero,exempt'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'currency' => ['nullable', 'string', 'size:3'],
            'terms' => ['nullable', 'string'],
            'payment_terms' => ['nullable', 'string'],
            'internal_notes' => ['nullable', 'string'],
            'delivery_address' => ['nullable', 'string'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'delivery_schedule' => ['nullable', 'array'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.expected_delivery_date' => ['nullable', 'date'],
            'lines.*.warranty_months' => ['nullable', 'integer', 'min:0'],
            'lines.*.warranty_terms' => ['nullable', 'string', 'max:255'],
            'lines.*.procurement_category' => ['nullable', 'string', 'max:30'],
            'lines.*.project_id' => ['nullable', 'exists:projects,id'],
        ];
    }
}
