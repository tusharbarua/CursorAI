<?php

namespace App\Modules\Projects\Requests;

use App\Support\InstallationCertificateAuthorization;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInstallationCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return InstallationCertificateAuthorization::canUpdate($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_name' => ['sometimes', 'string', 'max:255'],
            'customer_address' => ['sometimes', 'string'],
            'pv_module_size_wp' => ['sometimes', 'numeric', 'min:0.0001'],
            'pv_module_count' => ['sometimes', 'integer', 'min:1'],
            'module_model_number' => ['sometimes', 'string', 'max:255'],
            'inverter_model_number' => ['sometimes', 'string', 'max:255'],
            'inverter_ac_capacity_kw' => ['sometimes', 'numeric', 'min:0.0001'],
            'inverter_count' => ['sometimes', 'integer', 'min:1'],
            'installation_date' => ['sometimes', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'project_id' => ['nullable', 'exists:projects,id'],
        ];
    }
}
