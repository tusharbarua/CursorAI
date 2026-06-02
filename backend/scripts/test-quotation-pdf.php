<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

$quotation = Quotation::query()->latest('id')->first();
if (! $quotation) {
    echo "No quotation found\n";
    exit(1);
}

echo "Quotation: {$quotation->id} {$quotation->quotation_number}\n";

$start = microtime(true);
try {
    $pdf = app(QuotationPdfService::class)->output($quotation);
    $elapsed = round(microtime(true) - $start, 2);
    echo "OK bytes=" . strlen($pdf) . " time={$elapsed}s\n";
    file_put_contents('/tmp/test-quotation.pdf', $pdf);
} catch (Throwable $e) {
    echo "ERROR: {$e->getMessage()}\n{$e->getFile()}:{$e->getLine()}\n";
    exit(1);
}
