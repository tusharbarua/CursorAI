<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationLine;
use App\Support\BatteryProductSpecs;
use App\Support\InverterProductSpecs;
use App\Support\SolarPanelProductSpecs;
use Illuminate\Support\Facades\View;

$failures = 0;

$legacyBatterySpecs = [
    'brand' => 'LVTOPSUN',
    'model' => 'LVTS-512314-G4',
    'capacity' => '5.12',
    'voltage' => '51.2',
    'description' => 'Floor stand battery',
];

$resolvedLegacy = BatteryProductSpecs::resolveSpecsForPdf($legacyBatterySpecs, null);
$legacyEntries = BatteryProductSpecs::pdfEntries($resolvedLegacy);
$labels = array_column($legacyEntries, 'label');

foreach (['Manufacturer', 'Model number', 'Voltage', 'Stored Energy'] as $required) {
    if (! in_array($required, $labels, true)) {
        fwrite(STDERR, "FAIL: legacy mapping missing {$required}: " . implode(', ', $labels) . "\n");
        $failures++;
    }
}

if (in_array('Usable Energy', $labels, true) || in_array('DoD', $labels, true)) {
    fwrite(STDERR, "FAIL: battery PDF includes fields outside requested set\n");
    $failures++;
}

$batteryLine = QuotationLine::query()
    ->with(['product.category'])
    ->whereHas('product.category', fn ($q) => $q->where('code', 'BAT'))
    ->latest()
    ->first();

if (! $batteryLine) {
    fwrite(STDERR, "FAIL: no BAT quotation line found\n");
    exit(1);
}

$isBattery = BatteryProductSpecs::isBatteryPdfLine($batteryLine->specifications, $batteryLine->product);
$isInverter = InverterProductSpecs::isInverterLine($batteryLine->specifications);
$isPanel = SolarPanelProductSpecs::isPanelPdfLine($batteryLine->specifications, $batteryLine->product);

if (! $isBattery) {
    fwrite(STDERR, "FAIL: BAT line {$batteryLine->id} not detected as battery\n");
    $failures++;
}

if ($isInverter || $isPanel) {
    fwrite(STDERR, "FAIL: BAT line {$batteryLine->id} incorrectly detected as inverter/panel\n");
    $failures++;
}

$entries = BatteryProductSpecs::pdfEntries(
    BatteryProductSpecs::resolveSpecsForPdf($batteryLine->specifications, $batteryLine->product)
);

if ($entries === []) {
    fwrite(STDERR, "FAIL: BAT line {$batteryLine->id} produced no PDF entries\n");
    $failures++;
}

$html = View::make('pdf.partials.quotation-line-row', [
    'line' => $batteryLine,
    'lineNum' => 1,
    'vatEnabled' => true,
])->render();

$manufacturerCount = substr_count($html, 'line-spec-label">Manufacturer:');
$compactCount = substr_count($html, 'line-spec--compact');

if ($manufacturerCount !== 1) {
    fwrite(STDERR, "FAIL: expected 1 Manufacturer label, found {$manufacturerCount}\n");
    $failures++;
}

if ($compactCount !== 1) {
    fwrite(STDERR, "FAIL: expected 1 compact block, found {$compactCount}\n");
    $failures++;
}

if (! str_contains($html, 'line-spec-label">Battery type:') && ! str_contains($html, 'line-spec-label">Model number:')) {
    fwrite(STDERR, "FAIL: battery compact block missing expected labels\n");
    $failures++;
}

$panelLine = QuotationLine::query()
    ->with(['product.category'])
    ->whereHas('product.category', fn ($q) => $q->where('code', 'PNL'))
    ->latest()
    ->first();

if ($panelLine) {
    $panelHtml = View::make('pdf.partials.quotation-line-row', [
        'line' => $panelLine,
        'lineNum' => 2,
        'vatEnabled' => true,
    ])->render();

    if (substr_count($panelHtml, 'line-spec-label">Brand:') !== 1) {
        fwrite(STDERR, "FAIL: panel regression after battery change\n");
        $failures++;
    }
}

if ($failures > 0) {
    exit(1);
}

echo 'OK battery PDF line=' . $batteryLine->id . ' entries=' . count($entries) . PHP_EOL;
echo 'Sample: ' . implode(' | ', array_map(fn ($e) => $e['label'] . ': ' . $e['value'], array_slice($entries, 0, 6))) . PHP_EOL;
