<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\InstallationCertificateResource;
use App\Modules\Projects\Models\InstallationCertificate;
use App\Modules\Projects\Requests\StoreInstallationCertificateRequest;
use App\Modules\Projects\Requests\UpdateInstallationCertificateRequest;
use App\Modules\Projects\Services\InstallationCertificatePdfService;
use App\Modules\Projects\Services\InstallationCertificateService;
use App\Support\InstallationCertificateAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstallationCertificateController extends ApiController
{
    public function __construct(
        protected InstallationCertificateService $certificates,
        protected InstallationCertificatePdfService $pdf
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->certificates->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'installation_date', 'min_dc_kwp', 'max_dc_kwp', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($certificate) => new InstallationCertificateResource($certificate))
        );
    }

    public function stats(Request $request): JsonResponse
    {
        $stats = $this->certificates->statistics($request->user()->organization_id);

        return $this->success([
            'total_certificates' => $stats['total_certificates'],
            'certificates_this_year' => $stats['certificates_this_year'],
            'installed_capacity_certified_kwp' => $stats['installed_capacity_certified_kwp'],
            'latest_certificates' => InstallationCertificateResource::collection($stats['latest_certificates']),
        ]);
    }

    public function store(StoreInstallationCertificateRequest $request): JsonResponse
    {
        $certificate = $this->certificates->create(
            $request->user()->organization_id,
            $request->user()->id,
            $request->validated()
        );

        return $this->created(new InstallationCertificateResource($certificate));
    }

    public function show(InstallationCertificate $installationCertificate): JsonResponse
    {
        return $this->success(new InstallationCertificateResource(
            $this->certificates->loadFull($installationCertificate)
        ));
    }

    public function update(
        UpdateInstallationCertificateRequest $request,
        InstallationCertificate $installationCertificate
    ): JsonResponse {
        $certificate = $this->certificates->update(
            $installationCertificate,
            $request->user()->id,
            $request->validated()
        );

        return $this->success(new InstallationCertificateResource($certificate));
    }

    public function destroy(Request $request, InstallationCertificate $installationCertificate): JsonResponse
    {
        abort_unless(
            InstallationCertificateAuthorization::canDelete($request->user()),
            403,
            'Only Super Admin may delete installation certificates.'
        );

        $this->certificates->delete($installationCertificate);

        return $this->success(null, 'Installation certificate deleted.');
    }

    public function pdf(InstallationCertificate $installationCertificate)
    {
        return $this->pdf->download($installationCertificate);
    }
}
