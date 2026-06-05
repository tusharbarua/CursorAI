<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationLine;
use App\Support\InverterProductSpecs;
use App\Support\SolarPanelProductSpecs;
use Illuminate\Support\Facades\View;

$failures = 0;

$legacyInverterSpecs = [
    'brand' => 'Growatt',
    'model' => 'MIN 5000TL-XH',
    'capacity' => '5kW',
];

if (SolarPanelProductSpecs::isPanelPdfLine($legacyInverterSpecs, null)) {
    fwrite(STDERR, "FAIL: legacy inverter specs must not be treated as panel\n");
    $failures++;
}

$panelLineSpecs = [
    'brand' => 'JA SOLAR',
    'model' => 'JAM66D45 615LB',
    'description' => 'Mono panel',
    '_panel_wattage' => 615,
    '_solar_category' => 'panel',
];

if (! SolarPanelProductSpecs::isPanelPdfLine($panelLineSpecs, null)) {
    fwrite(STDERR, "FAIL: panel marker specs must be detected as panel\n");
    $failures++;
}

$panelLine = QuotationLine::query()
    ->with(['product.category'])
    ->whereHas('product.category', fn ($q) => $q->where('code', 'PNL'))
    ->latest()
    ->first();

if (! $panelLine) {
    fwrite(STDERR, "FAIL: no PNL quotation line found for PDF verification\n");
    exit(1);
}

$resolved = SolarPanelProductSpecs::resolveSpecsForPdf($panelLine->specifications, $panelLine->product);
$entries = SolarPanelProductSpecs::pdfEntries($resolved);

if ($entries === []) {
    fwrite(STDERR, "FAIL: panel line {$panelLine->id} produced no PDF entries\n");
    $failures++;
}

$labels = array_column($entries, 'label');
foreach (['Brand', 'Model', 'Watt'] as $required) {
    if (! in_array($required, $labels, true)) {
        fwrite(STDERR, "FAIL: missing {$required} in entries: " . implode(', ', $labels) . "\n");
        $failures++;
    }
}

$html = View::make('pdf.partials.quotation-line-row', [
    'line' => $panelLine,
    'lineNum' => 1,
    'vatEnabled' => true,
])->render();

foreach (['line-spec--compact', 'line-spec-label', 'Brand:', 'Watt:'] as $needle) {
    if (! str_contains($html, $needle)) {
        fwrite(STDERR, "FAIL: rendered HTML missing {$needle}\n");
        $failures++;
    }
}

if (str_contains($html, 'line-spec--stacked')) {
    fwrite(STDERR, "FAIL: panel HTML still uses stacked layout\n");
    $failures++;
}

$brandLabelCount = substr_count($html, 'line-spec-label">Brand:');
if ($brandLabelCount !== 1) {
    fwrite(STDERR, "FAIL: expected 1 Brand label, found {$brandLabelCount}\n");
    $failures++;
}

$compactBlockCount = substr_count($html, 'line-spec--compact');
if ($compactBlockCount !== 1) {
    fwrite(STDERR, "FAIL: expected 1 compact spec block, found {$compactBlockCount}\n");
    $failures++;
}

$inverterLine = QuotationLine::query()
    ->with(['product.category'])
    ->whereHas('product.category', fn ($q) => $q->where('code', 'INV'))
    ->latest()
    ->first();

if ($inverterLine) {
    $isPanel = SolarPanelProductSpecs::isPanelPdfLine($inverterLine->specifications, $inverterLine->product);
    if ($isPanel) {
        fwrite(STDERR, "FAIL: inverter line {$inverterLine->id} incorrectly detected as panel\n");
        $failures++;
    }

    if (InverterProductSpecs::isInverterLine($inverterLine->specifications)) {
        $inverterHtml = View::make('pdf.partials.quotation-line-row', [
            'line' => $inverterLine,
            'lineNum' => 2,
            'vatEnabled' => true,
        ])->render();

        if (! str_contains($inverterHtml, 'line-spec--compact')) {
            fwrite(STDERR, "FAIL: inverter compact block missing after panel fix\n");
            $failures++;
        }
    }
}

if ($failures > 0) {
    exit(1);
}

echo 'OK panel PDF verification line=' . $panelLine->id . ' entries=' . count($entries) . PHP_EOL;
echo 'Sample: ' . implode(' | ', array_map(fn ($e) => $e['label'] . ': ' . $e['value'], array_slice($entries, 0, 5))) . PHP_EOL;
