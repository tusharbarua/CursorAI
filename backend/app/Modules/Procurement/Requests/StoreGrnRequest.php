<?php

namespace App\Modules\Procurement\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreGrnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'purchase_order_id' => ['required', 'exists:purchase_orders,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'received_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'inspection_notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_line_id' => ['nullable', 'exists:purchase_order_lines,id'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.quantity_received' => ['required', 'numeric', 'min:0'],
            'items.*.quantity_damaged' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.vat_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:50'],
            'items.*.serial_number' => ['nullable', 'string', 'max:50'],
            'items.*.warehouse_id' => ['nullable', 'exists:warehouses,id'],
            'items.*.inspection_notes' => ['nullable', 'string'],
        ];
    }
}
