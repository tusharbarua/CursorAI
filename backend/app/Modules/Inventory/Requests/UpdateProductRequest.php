<?php

namespace App\Modules\Inventory\Requests;

use App\Support\ProductAuthorization;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ProductAuthorization::canManage($this->user());
    }

    protected function prepareForValidation(): void
    {
        $nullable = [
            'category_id',
            'default_supplier_id',
            'inventory_account_id',
            'warranty_months',
            'barcode',
            'qr_code',
            'brand',
            'model',
            'description',
        ];

        $merged = [];
        foreach ($nullable as $field) {
            if ($this->has($field) && $this->input($field) === '') {
                $merged[$field] = null;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'sku' => ['sometimes', 'string', 'max:50'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
            'standard_cost' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0'],
            'track_serial' => ['nullable', 'boolean'],
            'track_batch' => ['nullable', 'boolean'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0'],
            'wattage' => ['nullable', 'numeric', 'min:0'],
            'capacity' => ['nullable', 'numeric', 'min:0'],
            'voltage' => ['nullable', 'numeric', 'min:0'],
            'current_rating' => ['nullable', 'numeric', 'min:0'],
            'warranty_months' => ['nullable', 'integer', 'min:0'],
            'barcode' => ['nullable', 'string', 'max:50'],
            'qr_code' => ['nullable', 'string', 'max:100'],
            'tax_category' => ['nullable', 'string', 'max:30'],
            'default_supplier_id' => ['nullable', 'exists:suppliers,id'],
            'inventory_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'is_active' => ['nullable', 'boolean'],
            'specifications' => ['nullable', 'array'],
        ];
    }
}
