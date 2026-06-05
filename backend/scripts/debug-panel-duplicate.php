<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationLine;
use App\Support\InverterProductSpecs;
use App\Support\SolarPanelProductSpecs;
use Illuminate\Support\Facades\View;

$line = QuotationLine::query()
    ->with(['product.category'])
    ->whereHas('product.category', fn ($q) => $q->where('code', 'PNL'))
    ->latest()
    ->first();

if (! $line) {
    exit("No panel line\n");
}

$lineSpecs = $line->specifications;
$product = $line->product;
$isInverter = InverterProductSpecs::isInverterLine($lineSpecs);
$isPanel = SolarPanelProductSpecs::isPanelPdfLine($lineSpecs, $product);

echo "line={$line->id} isInverter=" . ($isInverter ? 'Y' : 'N') . " isPanel=" . ($isPanel ? 'Y' : 'N') . "\n";
echo "inverterEntries=" . count(InverterProductSpecs::pdfEntries($lineSpecs)) . "\n";
echo "panelEntries=" . count(SolarPanelProductSpecs::pdfEntries(SolarPanelProductSpecs::resolveSpecsForPdf($lineSpecs, $product))) . "\n";

$html = View::make('pdf.partials.quotation-line-row', [
    'line' => $line,
    'lineNum' => 1,
    'vatEnabled' => true,
])->render();

echo 'Brand: count=' . substr_count($html, 'line-spec-label">Brand:') . "\n";
echo 'compact blocks=' . substr_count($html, 'line-spec--compact') . "\n";
