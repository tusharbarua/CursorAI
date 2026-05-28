<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = app(QuotationPdfService::class)->output(Quotation::query()->first());
preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);
$decoded = @gzuncompress($matches[1][0]) ?: @gzinflate(substr($matches[1][0], 2)) ?: $matches[1][0];

preg_match_all('/BT\s+([\d.+-]+)\s+([\d.+-]+)\s+Td/m', $decoded, $bt, PREG_SET_ORDER);
$highX = array_filter($bt, static fn ($m) => (float) $m[1] > 523.28);
echo 'Text blocks with x > 523.28: ' . count($highX) . "\n";
foreach ($highX as $m) {
    echo "  x={$m[1]} y={$m[2]}\n";
}

preg_match_all('/([\d.+-]+)\s+([\d.+-]+)\s+([\d.+-]+)\s+([\d.+-]+)\s+re/m', $decoded, $re, PREG_SET_ORDER);
$wide = array_filter($re, static fn ($m) => (float) $m[1] + (float) $m[3] > 530);
echo 'Rects extending past 523: ' . count($wide) . "\n";
foreach (array_slice($wide, 0, 5) as $m) {
    echo "  x={$m[1]} y={$m[2]} w={$m[3]} h={$m[4]} right=" . ((float) $m[1] + (float) $m[3]) . "\n";
}

// Content edges from path lines
preg_match_all('/72\.000\s+([\d.+-]+)\s+m\s+523\.280/m', $decoded, $lines, PREG_SET_ORDER);
echo 'Content width lines: ' . count($lines) . "\n";
