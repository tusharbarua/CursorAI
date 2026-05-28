<?php

namespace App\Modules\Sales\Requests;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

class StoreQuotationRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $payload = $this->all();

        if (array_key_exists('customer_id', $payload) && ($payload['customer_id'] === '' || $payload['customer_id'] === null)) {
            unset($payload['customer_id']);
        }

        foreach (['guest_name', 'guest_email', 'guest_phone', 'guest_address', 'contact_person'] as $field) {
            if (array_key_exists($field, $payload) && is_string($payload[$field])) {
                $payload[$field] = trim($payload[$field]) ?: null;
            }
        }

        $this->replace($payload);
    }

    public function rules(): array
    {
        $organizationId = $this->user()?->organization_id;

        return [
            'customer_id' => [
                'nullable',
                'required_without:guest_name',
                Rule::exists('customers', 'id')->where(
                    fn ($q) => $organizationId ? $q->where('organization_id', $organizationId) : $q
                ),
            ],
            'guest_name' => ['nullable', 'required_without:customer_id', 'string', 'max:255'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'guest_address' => ['nullable', 'string'],
            'is_guest_customer' => ['nullable', 'boolean'],
            'save_to_crm' => ['nullable', 'boolean'],
            'lead_id' => ['nullable', 'exists:leads,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'quotation_template_id' => ['nullable', 'exists:quotation_templates,id'],
            'quotation_terms_id' => ['nullable', 'exists:quotation_terms,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'project_location' => ['nullable', 'string'],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'validity_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_type' => ['nullable', 'in:standard,reduced,zero,exempt'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'vat_enabled' => ['nullable', 'boolean'],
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
