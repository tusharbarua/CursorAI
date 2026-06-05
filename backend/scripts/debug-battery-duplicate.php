<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationLine;
use App\Support\BatteryProductSpecs;
use App\Support\CableProductSpecs;
use App\Support\InverterProductSpecs;
use Illuminate\Support\Facades\View;

$line = QuotationLine::query()->with(['product.category'])->whereHas('product.category', fn ($q) => $q->where('code', 'BAT'))->latest()->first();
$specs = $line->specifications;
$product = $line->product;

echo 'line=' . $line->id . ' sku=' . $product->sku . PHP_EOL;
echo 'isBattery=' . (BatteryProductSpecs::isBatteryPdfLine($specs, $product) ? 'Y' : 'N') . PHP_EOL;
echo 'isCable=' . (CableProductSpecs::isCablePdfLine($specs, $product) ? 'Y' : 'N') . PHP_EOL;
echo 'isInverter=' . (InverterProductSpecs::isInverterLine($specs) ? 'Y' : 'N') . PHP_EOL;

$html = View::make('pdf.partials.quotation-line-row', ['line' => $line, 'lineNum' => 1, 'vatEnabled' => true])->render();
echo 'compact=' . substr_count($html, 'line-spec--compact') . ' Manufacturer=' . substr_count($html, 'line-spec-label">Manufacturer:') . PHP_EOL;
