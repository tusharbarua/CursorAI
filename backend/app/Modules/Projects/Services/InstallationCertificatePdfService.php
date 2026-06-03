<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\InstallationCertificate;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\CertificateVerification;
use App\Support\CoordinateFormatter;
use App\Support\PdfQrCode;
use App\Support\PdfRenderer;
use App\Support\QuotationProposalSignature;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InstallationCertificatePdfService
{
    public function generate(InstallationCertificate $certificate): \Barryvdh\DomPDF\PDF
    {
        $certificate->load(['project', 'creator']);

        $template = QuotationTemplate::query()
            ->where('organization_id', $certificate->organization_id)
            ->where('is_default', true)
            ->first();

        $proposalSignature = QuotationProposalSignature::resolve($template);
        $proposalSignature['companyName'] = self::normalizeCompanyName($proposalSignature['companyName']);
        $verificationUrl = CertificateVerification::url($certificate->certificate_number);
        $qrDataUri = PdfQrCode::dataUri($verificationUrl, 110);
        $coordinates = CoordinateFormatter::pair(
            $certificate->latitude !== null ? (float) $certificate->latitude : null,
            $certificate->longitude !== null ? (float) $certificate->longitude : null
        );

        return PdfRenderer::configure(Pdf::loadView('pdf.installation-certificate', [
            'certificate' => $certificate,
            'template' => $template,
            'proposalSignature' => $proposalSignature,
            'verificationUrl' => $verificationUrl,
            'qrDataUri' => $qrDataUri,
            'installedDcCapacity' => InstallationCertificateService::formatDcCapacityKwp(
                (float) $certificate->installed_dc_capacity_wp
            ),
            'totalAcCapacity' => InstallationCertificateService::formatAcCapacityKw(
                (float) $certificate->total_ac_capacity_kw
            ),
            'coordinatesDms' => CoordinateFormatter::display(
                $certificate->latitude !== null ? (float) $certificate->latitude : null,
                $certificate->longitude !== null ? (float) $certificate->longitude : null
            ),
            'coordinates' => $coordinates,
        ]));
    }

    public function download(InstallationCertificate $certificate): Response
    {
        $filename = "{$certificate->certificate_number}.pdf";

        return $this->generate($certificate)->download($filename);
    }

    public function stream(InstallationCertificate $certificate): Response
    {
        return $this->generate($certificate)->stream("{$certificate->certificate_number}.pdf");
    }

    protected static function normalizeCompanyName(string $name): string
    {
        $normalized = preg_replace('/\s+Ltd\.?$/i', '', trim($name)) ?? trim($name);

        return $normalized !== '' ? $normalized : 'Alektra Renewable';
    }
}
