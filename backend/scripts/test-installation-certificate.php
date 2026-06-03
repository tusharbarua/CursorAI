<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Projects\Services\InstallationCertificatePdfService;
use App\Modules\Projects\Services\InstallationCertificateService;
use App\Support\CoordinateFormatter;

$user = User::query()
    ->where('is_active', true)
    ->whereHas('roles', fn ($q) => $q->where('name', 'sales'))
    ->first();

if (! $user) {
    fwrite(STDERR, "No active sales user found.\n");
    exit(1);
}

app()->instance('current_organization_id', $user->organization_id);

$service = app(InstallationCertificateService::class);

$dc = InstallationCertificateService::calculateInstalledDcCapacityWp(710, 28);
$ac = InstallationCertificateService::calculateTotalAcCapacityKw(15, 2);

if ($dc !== 19880.0) {
    fwrite(STDERR, "DC calc failed: expected 19880, got {$dc}\n");
    exit(1);
}

if ($ac !== 30.0) {
    fwrite(STDERR, "AC calc failed: expected 30, got {$ac}\n");
    exit(1);
}

$dms = CoordinateFormatter::display(22.356789, 91.823456);
if ($dms !== '22°21\'24.44"N 91°49\'24.44"E') {
    fwrite(STDERR, "DMS failed: {$dms}\n");
    exit(1);
}

$certificate = $service->create($user->organization_id, $user->id, [
    'customer_name' => 'Smoke Test Customer',
    'customer_address' => "123 Test Road\nChattogram",
    'pv_module_size_wp' => 710,
    'pv_module_count' => 28,
    'module_model_number' => 'LONGi LR7-72HTH-710M',
    'inverter_model_number' => 'Sungrow SG15RT',
    'inverter_ac_capacity_kw' => 15,
    'inverter_count' => 2,
    'installation_date' => now()->toDateString(),
    'latitude' => 22.356789,
    'longitude' => 91.823456,
]);

if (! str_starts_with($certificate->certificate_number, 'ALR-SC-' . now()->format('Y') . '-')) {
    fwrite(STDERR, "Bad certificate number: {$certificate->certificate_number}\n");
    exit(1);
}

$pdf = app(InstallationCertificatePdfService::class)->generate($certificate);
$html = $pdf->getDomPDF()->output_html();

if (! str_contains($html, 'Solar Installation Certificate')) {
    fwrite(STDERR, "PDF missing title\n");
    exit(1);
}

echo "OK certificate={$certificate->certificate_number} id={$certificate->id}\n";
echo "DC=" . InstallationCertificateService::formatDcCapacityKwp($dc) . "\n";
echo "AC=" . InstallationCertificateService::formatAcCapacityKw($ac) . "\n";
echo "DMS={$dms}\n";
