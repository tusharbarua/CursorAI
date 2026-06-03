<?php

namespace App\Http\Controllers\Api\V1;

use App\Modules\Projects\Models\InstallationCertificate;
use App\Modules\Projects\Services\InstallationCertificateService;
use App\Support\CertificateVerification;
use App\Support\CoordinateFormatter;
use Illuminate\Http\JsonResponse;

class PublicCertificateVerifyController extends ApiController
{
    public function show(string $certificateNumber): JsonResponse
    {
        $certificate = InstallationCertificate::withoutGlobalScope('organization')
            ->where('certificate_number', $certificateNumber)
            ->where('status', 'issued')
            ->first();

        if (! $certificate) {
            return $this->error('Certificate not found or not valid.', 404);
        }

        $installedWp = (float) $certificate->installed_dc_capacity_wp;
        $totalAcKw = (float) $certificate->total_ac_capacity_kw;

        return $this->success([
            'verified' => true,
            'title' => 'Certificate Verified',
            'certificate_number' => $certificate->certificate_number,
            'customer_name' => $certificate->customer_name,
            'installation_date' => $certificate->installation_date?->format('d M Y'),
            'installed_dc_capacity' => InstallationCertificateService::formatDcCapacityKwp($installedWp),
            'total_ac_capacity' => InstallationCertificateService::formatAcCapacityKw($totalAcKw),
            'status' => $certificate->status,
            'issued_by' => 'Alektra Renewable',
            'coordinates_dms' => CoordinateFormatter::display(
                $certificate->latitude !== null ? (float) $certificate->latitude : null,
                $certificate->longitude !== null ? (float) $certificate->longitude : null
            ),
            'verification_url' => CertificateVerification::url($certificate->certificate_number),
        ]);
    }
}
