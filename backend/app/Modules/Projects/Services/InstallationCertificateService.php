<?php

namespace App\Modules\Projects\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Modules\Projects\Models\InstallationCertificate;
use App\Support\CertificateVerification;
use App\Support\DocumentSequenceService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InstallationCertificateService
{
    public function __construct(
        protected DocumentSequenceService $sequences,
        protected NotificationService $notifications
    ) {}

    public static function calculateInstalledDcCapacityWp(float $moduleSizeWp, int $moduleCount): float
    {
        return round($moduleSizeWp * $moduleCount, 4);
    }

    public static function calculateTotalAcCapacityKw(float $inverterCapacityKw, int $inverterCount): float
    {
        return round($inverterCapacityKw * $inverterCount, 4);
    }

    public static function formatDcCapacityKwp(float $installedDcCapacityWp): string
    {
        return number_format($installedDcCapacityWp / 1000, 2) . ' kWp';
    }

    public static function formatAcCapacityKw(float $totalAcCapacityKw): string
    {
        return number_format($totalAcCapacityKw, 2) . ' kW';
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = InstallationCertificate::query()
            ->where('organization_id', $organizationId)
            ->with(['project', 'creator']);

        $this->applyFilters($query, $filters);

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    /**
     * @return array<string, mixed>
     */
    public function statistics(int $organizationId): array
    {
        $year = (int) now()->format('Y');

        $total = InstallationCertificate::query()
            ->where('organization_id', $organizationId)
            ->count();

        $thisYear = InstallationCertificate::query()
            ->where('organization_id', $organizationId)
            ->whereYear('installation_date', $year)
            ->count();

        $installedCapacityKwp = (float) InstallationCertificate::query()
            ->where('organization_id', $organizationId)
            ->sum('installed_dc_capacity_wp') / 1000;

        $latest = InstallationCertificate::query()
            ->where('organization_id', $organizationId)
            ->with(['creator'])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        return [
            'total_certificates' => $total,
            'certificates_this_year' => $thisYear,
            'installed_capacity_certified_kwp' => round($installedCapacityKwp, 2),
            'latest_certificates' => $latest,
        ];
    }

    public function create(int $organizationId, int $userId, array $data): InstallationCertificate
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $payload = $this->preparePayload($organizationId, $userId, $data);
            $creator = User::query()->find($userId);

            $certificate = null;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $payload['certificate_number'] = $this->sequences->next(
                    $organizationId,
                    DocumentSequenceService::TYPE_INSTALLATION_CERTIFICATE,
                    null,
                    $creator,
                    ['customer_name' => $payload['customer_name']]
                );

                try {
                    $certificate = InstallationCertificate::create($payload);
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt === 4) {
                        throw $e;
                    }
                }
            }

            if (! $certificate) {
                throw new InvalidArgumentException('Could not allocate a unique certificate number.');
            }

            $certificate = $this->loadFull($certificate);

            $this->notifications->notifyInstallationCertificateIssued(
                $organizationId,
                [
                    'reference' => $certificate->certificate_number,
                    'customer_name' => $certificate->customer_name,
                    'installation_date' => $certificate->installation_date?->format('d-M-Y'),
                    'installed_dc_capacity' => self::formatDcCapacityKwp((float) $certificate->installed_dc_capacity_wp),
                    'total_ac_capacity' => self::formatAcCapacityKw((float) $certificate->total_ac_capacity_kw),
                    'created_by' => $creator?->name ?? 'Unknown user',
                    'certificate_id' => $certificate->id,
                    'href' => '/projects/certificates/' . $certificate->id,
                    'verify_url' => CertificateVerification::url($certificate->certificate_number),
                ]
            );

            return $certificate;
        });
    }

    public function update(InstallationCertificate $certificate, int $userId, array $data): InstallationCertificate
    {
        $merged = array_merge([
            'customer_name' => $certificate->customer_name,
            'customer_address' => $certificate->customer_address,
            'pv_module_size_wp' => $certificate->pv_module_size_wp,
            'pv_module_count' => $certificate->pv_module_count,
            'module_model_number' => $certificate->module_model_number,
            'inverter_model_number' => $certificate->inverter_model_number,
            'inverter_ac_capacity_kw' => $certificate->inverter_ac_capacity_kw,
            'inverter_count' => $certificate->inverter_count,
            'installation_date' => $certificate->installation_date?->format('Y-m-d'),
            'latitude' => $certificate->latitude,
            'longitude' => $certificate->longitude,
            'project_id' => $certificate->project_id,
            'status' => $certificate->status,
        ], $data);

        $payload = $this->preparePayload($certificate->organization_id, $userId, $merged, $certificate);
        unset($payload['certificate_number'], $payload['created_by'], $payload['organization_id']);

        $certificate->update($payload);

        return $this->loadFull($certificate->fresh());
    }

    public function delete(InstallationCertificate $certificate): void
    {
        $certificate->delete();
    }

    public function loadFull(InstallationCertificate $certificate): InstallationCertificate
    {
        return $certificate->load(['project', 'creator', 'updater']);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function applyFilters(Builder $query, array $filters): void
    {
        if ($search = $filters['search'] ?? null) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('certificate_number', 'ilike', "%{$search}%")
                    ->orWhere('customer_name', 'ilike', "%{$search}%")
                    ->orWhere('module_model_number', 'ilike', "%{$search}%")
                    ->orWhere('inverter_model_number', 'ilike', "%{$search}%")
                    ->orWhere('customer_address', 'ilike', "%{$search}%");
            });
        }

        if ($installationDate = $filters['installation_date'] ?? null) {
            $query->whereDate('installation_date', $installationDate);
        }

        if ($minDcKwp = $filters['min_dc_kwp'] ?? null) {
            $query->where('installed_dc_capacity_wp', '>=', (float) $minDcKwp * 1000);
        }

        if ($maxDcKwp = $filters['max_dc_kwp'] ?? null) {
            $query->where('installed_dc_capacity_wp', '<=', (float) $maxDcKwp * 1000);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function preparePayload(
        int $organizationId,
        int $userId,
        array $data,
        ?InstallationCertificate $existing = null
    ): array {
        $moduleSize = (float) ($data['pv_module_size_wp'] ?? $existing?->pv_module_size_wp ?? 0);
        $moduleCount = (int) ($data['pv_module_count'] ?? $existing?->pv_module_count ?? 0);
        $inverterKw = (float) ($data['inverter_ac_capacity_kw'] ?? $existing?->inverter_ac_capacity_kw ?? 0);
        $inverterCount = (int) ($data['inverter_count'] ?? $existing?->inverter_count ?? 0);

        return [
            'organization_id' => $organizationId,
            'status' => $data['status'] ?? $existing?->status ?? 'issued',
            'customer_name' => $data['customer_name'],
            'customer_address' => $data['customer_address'],
            'pv_module_size_wp' => $moduleSize,
            'pv_module_count' => $moduleCount,
            'module_model_number' => $data['module_model_number'],
            'inverter_model_number' => $data['inverter_model_number'],
            'installed_dc_capacity_wp' => self::calculateInstalledDcCapacityWp($moduleSize, $moduleCount),
            'inverter_ac_capacity_kw' => $inverterKw,
            'inverter_count' => $inverterCount,
            'total_ac_capacity_kw' => self::calculateTotalAcCapacityKw($inverterKw, $inverterCount),
            'installation_date' => $data['installation_date'],
            'latitude' => array_key_exists('latitude', $data) ? $data['latitude'] : $existing?->latitude,
            'longitude' => array_key_exists('longitude', $data) ? $data['longitude'] : $existing?->longitude,
            'project_id' => $data['project_id'] ?? $existing?->project_id,
            'created_by' => $existing?->created_by ?? $userId,
            'updated_by' => $userId,
        ];
    }
}
