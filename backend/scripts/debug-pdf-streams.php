<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = app(QuotationPdfService::class)->output(Quotation::query()->first());
preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);

foreach ($matches[1] as $i => $stream) {
    $decoded = @gzuncompress($stream) ?: @gzinflate(substr($stream, 2)) ?: $stream;
    if (! str_contains($decoded, 'BT')) {
        continue;
    }
    echo "=== Stream {$i} (len " . strlen($decoded) . ") ===\n";
    echo substr($decoded, 0, 800) . "\n\n";
}
