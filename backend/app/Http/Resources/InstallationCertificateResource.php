<?php

namespace App\Http\Resources;

use App\Modules\Projects\Services\InstallationCertificateService;
use App\Support\CertificateVerification;
use App\Support\CoordinateFormatter;
use Illuminate\Http\Request;

class InstallationCertificateResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        $installedWp = (float) $this->installed_dc_capacity_wp;
        $totalAcKw = (float) $this->total_ac_capacity_kw;

        return [
            'id' => $this->id,
            'certificate_number' => $this->certificate_number,
            'status' => $this->status,
            'customer_name' => $this->customer_name,
            'customer_address' => $this->customer_address,
            'pv_module_size_wp' => (float) $this->pv_module_size_wp,
            'pv_module_count' => (int) $this->pv_module_count,
            'module_model_number' => $this->module_model_number,
            'inverter_model_number' => $this->inverter_model_number,
            'installed_dc_capacity_wp' => $installedWp,
            'installed_dc_capacity_kwp' => round($installedWp / 1000, 2),
            'installed_dc_capacity_display' => InstallationCertificateService::formatDcCapacityKwp($installedWp),
            'inverter_ac_capacity_kw' => (float) $this->inverter_ac_capacity_kw,
            'inverter_count' => (int) $this->inverter_count,
            'total_ac_capacity_kw' => $totalAcKw,
            'total_ac_capacity_display' => InstallationCertificateService::formatAcCapacityKw($totalAcKw),
            'installation_date' => $this->installation_date?->format('Y-m-d'),
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'coordinates_dms' => CoordinateFormatter::display(
                $this->latitude !== null ? (float) $this->latitude : null,
                $this->longitude !== null ? (float) $this->longitude : null
            ),
            'verification_url' => CertificateVerification::url($this->certificate_number),
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project'),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'creator' => $this->whenLoaded('creator'),
            'updater' => $this->whenLoaded('updater'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
