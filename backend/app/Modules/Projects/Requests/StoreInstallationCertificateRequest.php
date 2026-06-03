<?php

namespace App\Modules\Projects\Requests;

use App\Support\InstallationCertificateAuthorization;
use Illuminate\Foundation\Http\FormRequest;

class StoreInstallationCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return InstallationCertificateAuthorization::canCreate($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_address' => ['required', 'string'],
            'pv_module_size_wp' => ['required', 'numeric', 'min:0.0001'],
            'pv_module_count' => ['required', 'integer', 'min:1'],
            'module_model_number' => ['required', 'string', 'max:255'],
            'inverter_model_number' => ['required', 'string', 'max:255'],
            'inverter_ac_capacity_kw' => ['required', 'numeric', 'min:0.0001'],
            'inverter_count' => ['required', 'integer', 'min:1'],
            'installation_date' => ['required', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'project_id' => ['nullable', 'exists:projects,id'],
        ];
    }
}
