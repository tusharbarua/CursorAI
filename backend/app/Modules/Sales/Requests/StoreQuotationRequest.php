<?php

namespace App\Modules\Sales\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreQuotationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'lead_id' => ['nullable', 'exists:leads,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'quotation_template_id' => ['nullable', 'exists:quotation_templates,id'],
            'quotation_terms_id' => ['nullable', 'exists:quotation_terms,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'project_location' => ['nullable', 'string'],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_type' => ['nullable', 'in:standard,reduced,zero,exempt'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'currency' => ['nullable', 'string', 'size:3'],
            'capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'terms' => ['nullable', 'string'],
            'custom_terms_html' => ['nullable', 'string'],
            'internal_notes' => ['nullable', 'string'],
            'customer_notes' => ['nullable', 'string'],
            'solar_summary' => ['nullable', 'array'],
            'groups' => ['nullable', 'array'],
            'groups.*.name' => ['required_with:groups', 'string', 'max:255'],
            'groups.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'groups.*.temp_id' => ['nullable'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.item_type' => ['nullable', 'string', 'max:30'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.group_id' => ['nullable'],
            'lines.*.temp_group_id' => ['nullable'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.is_optional' => ['nullable', 'boolean'],
            'lines.*.specifications' => ['nullable', 'array'],
            'lines.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
