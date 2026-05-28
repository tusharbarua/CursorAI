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
    preg_match_all('/BT\s+([\d.+-]+)\s+([\d.+-]+)\s+Td/m', $decoded, $bt, PREG_SET_ORDER);
    if ($bt === []) {
        continue;
    }
    $ys = array_map(static fn ($m) => (float) $m[2], $bt);
    echo "Stream {$i}: BT max y=" . max($ys) . ' top=' . (841.89 - max($ys)) . "\n";
}
