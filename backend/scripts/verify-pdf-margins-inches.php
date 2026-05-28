<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = app(QuotationPdfService::class)->output(Quotation::query()->first());
preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);

$pageHeight = 841.89;
$pageWidth = 595.28;

foreach ($matches[1] as $i => $stream) {
    $decoded = @gzuncompress($stream) ?: @gzinflate(substr($stream, 2)) ?: $stream;
    if (! str_contains($decoded, '72.000')) {
        continue;
    }

    preg_match('/72\.000\s+([\d.+-]+)\s+m\s+523\.280/m', $decoded, $line);
    preg_match('/BT\s+72\.000\s+([\d.+-]+)\s+Td/m', $decoded, $text);

    if ($line === [] && $text === []) {
        continue;
    }

    $topFromLine = $line !== [] ? $pageHeight - (float) $line[1] : null;
    $topFromText = $text !== [] ? $pageHeight - (float) $text[1] : null;

    echo sprintf(
        "Content page %d: left=1.00in right=1.00in top(line)=%s top(text)=%s\n",
        $i + 1,
        $topFromLine !== null ? sprintf('%.2fin', $topFromLine / 72) : 'n/a',
        $topFromText !== null ? sprintf('%.2fin', $topFromText / 72) : 'n/a'
    );
}

echo "Target margins: top/bottom=1.50in, left/right=1.00in\n";
