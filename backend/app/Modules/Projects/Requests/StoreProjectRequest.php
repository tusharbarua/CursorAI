<?php

namespace App\Modules\Projects\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreProjectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'project_code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'customer_id' => ['required', 'exists:customers,id'],
            'lead_id' => ['nullable', 'exists:leads,id'],
            'project_type' => ['required', 'in:on_grid,off_grid,hybrid,pump,commercial,industrial'],
            'capacity_kw' => ['nullable', 'numeric', 'min:0'],
            'contract_value' => ['nullable', 'numeric', 'min:0'],
            'vat_amount' => ['nullable', 'numeric', 'min:0'],
            'site_address' => ['nullable', 'string'],
            'district' => ['nullable', 'string', 'max:100'],
            'project_manager_id' => ['nullable', 'exists:users,id'],
            'start_date' => ['nullable', 'date'],
            'engineering_notes' => ['nullable', 'string'],
            'status' => ['nullable', 'in:planning,active,on_hold,completed,cancelled'],
        ];
    }
}
