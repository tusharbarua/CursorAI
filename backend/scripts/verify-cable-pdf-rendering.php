<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationLine;
use App\Support\CableProductSpecs;
use App\Support\InverterProductSpecs;
use App\Support\SolarPanelProductSpecs;
use Illuminate\Support\Facades\View;

$failures = 0;

$legacySpecs = [
    'brand' => 'RR Kabel',
    'model' => 'SOLAR-4-R',
    'conductor_size' => '4mm2',
    'voltage' => '1500V',
    'description' => 'UV resistant DC cable',
];

$legacyEntries = CableProductSpecs::pdfEntries(CableProductSpecs::resolveSpecsForPdf($legacySpecs, null));
$labels = array_column($legacyEntries, 'label');

foreach (['Manufacturer', 'Cross Section', 'Voltage'] as $required) {
    if (! in_array($required, $labels, true)) {
        fwrite(STDERR, "FAIL: legacy mapping missing {$required}: " . implode(', ', $labels) . "\n");
        $failures++;
    }
}

if (in_array('Cable Category', $labels, true)) {
    fwrite(STDERR, "FAIL: cable PDF includes Cable Category field\n");
    $failures++;
}

$cableLine = QuotationLine::query()
    ->with(['product.category'])
    ->where(function ($query) {
        $query->whereHas('product.category', fn ($q) => $q->where('code', 'CBL'))
            ->orWhere('specifications->pricing_method', 'per_meter');
    })
    ->latest()
    ->first();

if (! $cableLine) {
    $cableLine = QuotationLine::query()
        ->with(['product.category'])
        ->whereNotNull('specifications')
        ->latest()
        ->get()
        ->first(fn ($line) => CableProductSpecs::isCablePdfLine($line->specifications, $line->product));
}

if (! $cableLine) {
    fwrite(STDERR, "FAIL: no cable quotation line found\n");
    exit(1);
}

$isCable = CableProductSpecs::isCablePdfLine($cableLine->specifications, $cableLine->product);
if (! $isCable) {
    fwrite(STDERR, "FAIL: cable line {$cableLine->id} not detected\n");
    $failures++;
}

if (InverterProductSpecs::isInverterLine($cableLine->specifications) && $isCable) {
    $htmlProbe = View::make('pdf.partials.quotation-line-row', [
        'line' => $cableLine,
        'lineNum' => 1,
        'vatEnabled' => true,
    ])->render();

    if (substr_count($htmlProbe, 'line-spec--compact') !== 1) {
        fwrite(STDERR, "FAIL: cable line rendered duplicate compact blocks\n");
        $failures++;
    }
}

$entries = CableProductSpecs::pdfEntries(
    CableProductSpecs::resolveSpecsForPdf($cableLine->specifications, $cableLine->product)
);

if ($entries === []) {
    fwrite(STDERR, "FAIL: cable line {$cableLine->id} produced no PDF entries\n");
    $failures++;
}

$html = View::make('pdf.partials.quotation-line-row', [
    'line' => $cableLine,
    'lineNum' => 1,
    'vatEnabled' => true,
])->render();

if (substr_count($html, 'line-spec-label">Manufacturer:') !== 1 && substr_count($html, 'line-spec-label">Cable Type:') !== 1) {
    fwrite(STDERR, "FAIL: cable compact block missing expected labels\n");
    $failures++;
}

if (substr_count($html, 'line-spec--compact') !== 1) {
    fwrite(STDERR, 'FAIL: expected 1 compact block, found ' . substr_count($html, 'line-spec--compact') . PHP_EOL);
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
        fwrite(STDERR, "FAIL: panel regression after cable change\n");
        $failures++;
    }
}

if ($failures > 0) {
    exit(1);
}

echo 'OK cable PDF line=' . $cableLine->id . ' entries=' . count($entries) . PHP_EOL;
echo 'Sample: ' . implode(' | ', array_map(fn ($e) => $e['label'] . ': ' . $e['value'], array_slice($entries, 0, 5))) . PHP_EOL;
