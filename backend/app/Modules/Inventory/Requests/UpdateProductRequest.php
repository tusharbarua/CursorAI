<?php

namespace App\Modules\Inventory\Requests;

use App\Modules\Inventory\Models\Product;
use App\Support\ProductAuthorization;
use App\Support\ProductSku;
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

        if ($this->exists('sku')) {
            $merged['sku'] = ProductSku::normalize($this->input('sku'));
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = (int) $this->user()->organization_id;
        /** @var \App\Modules\Inventory\Models\Product|null $product */
        $product = $this->route('product');
        $ignoreProductId = $product?->id;

        return [
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'sku' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail) use ($organizationId, $ignoreProductId): void {
                    $comparisonKey = ProductSku::comparisonKey(is_string($value) ? $value : null);
                    if ($comparisonKey === null) {
                        return;
                    }

                    $exists = Product::query()
                        ->where('organization_id', $organizationId)
                        ->whereNull('deleted_at')
                        ->whereRaw('LOWER(BTRIM(sku)) = ?', [$comparisonKey])
                        ->when($ignoreProductId, fn ($q) => $q->where('id', '!=', $ignoreProductId))
                        ->exists();

                    if ($exists) {
                        $fail('An active product already uses SKU '.ProductSku::normalize($value).'.');
                    }
                },
            ],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
            'pricing_method' => ['nullable', 'string', 'in:fixed_quantity,per_watt,per_meter'],
            'cable_category' => ['nullable', 'string', 'in:DC,AC'],
            'voltage_v' => ['nullable', 'numeric', 'min:0'],
            'cross_section_mm2' => ['nullable', 'string', 'max:10'],
            'ampere_rating_a' => ['nullable', 'numeric', 'min:0'],
            'cable_type' => ['nullable', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'battery_type' => ['nullable', 'string', 'max:50'],
            'voltage_level_type' => ['nullable', 'string', 'max:50'],
            'stored_energy_kwh' => ['nullable', 'numeric', 'min:0'],
            'usable_energy_kwh' => ['nullable', 'numeric', 'min:0'],
            'max_charge_discharge_rate_c' => ['nullable', 'numeric', 'min:0'],
            'recommended_charge_discharge_rate_c' => ['nullable', 'numeric', 'min:0'],
            'max_charge_current_a' => ['nullable', 'numeric', 'min:0'],
            'max_discharge_current_a' => ['nullable', 'numeric', 'min:0'],
            'dod_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'unit_pack_size_kwh' => ['nullable', 'numeric', 'min:0'],
            'number_of_packs' => ['nullable', 'integer', 'min:0'],
            'eol' => ['nullable', 'string', 'max:255'],
            'life_cycle_cycles' => ['nullable', 'numeric', 'min:0'],
            'warranty' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:100'],
            'origin' => ['nullable', 'string', 'max:100'],
            'inverter_type' => ['nullable', 'string', 'in:Ongrid,Hybrid,Offgrid'],
            'hybrid_voltage_level' => ['nullable', 'string', 'required_if:inverter_type,Hybrid', 'in:hybrid-low-voltage,hybrid-high-voltage'],
            'capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'mppt_count' => ['nullable', 'integer', 'min:0'],
            'strings_per_inverter' => ['nullable', 'integer', 'min:0'],
            'max_dc_input_current_per_mppt_a' => ['nullable', 'numeric', 'min:0'],
            'max_output_current_a' => ['nullable', 'numeric', 'min:0'],
            'max_input_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'rated_input_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'mppt_voltage_range' => ['nullable', 'string', 'max:100'],
            'output_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'ip_rating' => ['nullable', 'string', 'max:50'],
            'communication' => ['nullable', 'string', 'max:255'],
            'battery_input_voltage_v' => ['nullable', 'numeric', 'min:0'],
            'backup_power_capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'voc_v' => ['nullable', 'numeric', 'min:0'],
            'isc_a' => ['nullable', 'numeric', 'min:0'],
            'vmp_v' => ['nullable', 'numeric', 'min:0'],
            'imp_a' => ['nullable', 'numeric', 'min:0'],
            'dimension' => ['nullable', 'string', 'max:100'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'number_of_cells' => ['nullable', 'integer', 'min:0'],
            'efficiency_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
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
