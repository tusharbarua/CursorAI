<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationLine;
use App\Support\SolarPanelProductSpecs;

$lines = QuotationLine::query()
    ->with(['product.category'])
    ->whereNotNull('product_id')
    ->latest()
    ->limit(50)
    ->get();

$panelCount = 0;

foreach ($lines as $line) {
    $specs = is_array($line->specifications) ? $line->specifications : [];
    $product = $line->product;
    $isPanelCategory = $product && SolarPanelProductSpecs::isPanelCategory($product->category);
    $isPanel = SolarPanelProductSpecs::isPanelLine($specs);
    $entries = SolarPanelProductSpecs::pdfEntries($specs);

    if (! $isPanelCategory && ! $isPanel) {
        continue;
    }

    $panelCount++;
    echo sprintf(
        "Line %d product=%s category=%s isPanelLine=%s pdfEntries=%d specKeys=%s\n",
        $line->id,
        $product?->sku ?? 'n/a',
        $product?->category?->code ?? 'n/a',
        $isPanel ? 'yes' : 'no',
        count($entries),
        implode(',', array_slice(array_keys($specs), 0, 15))
    );

    if ($entries !== []) {
        echo '  labels: ' . implode(' | ', array_map(
            fn ($e) => $e['label'] . ': ' . $e['value'],
            $entries
        )) . "\n";
    }
}

echo "Panel-related lines checked: {$panelCount}\n";
