<?php

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreQuotationCostingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:32'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'lines.*.quotation_line_id' => ['nullable', 'integer'],
            'lines.*.source' => ['nullable', 'string', 'max:32'],
        ];
    }
}
