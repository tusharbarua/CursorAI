<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;
use App\Support\PdfRenderer;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = app(QuotationPdfService::class)->output(Quotation::query()->first());
preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);

$pageHeight = PdfRenderer::PAGE_HEIGHT_PT;
$pageWidth = PdfRenderer::PAGE_WIDTH_PT;
$expected = PdfRenderer::marginPoints();
$contentRight = $pageWidth - $expected['right'];
$leftPattern = sprintf('%.3f', $expected['left']);
$rightPattern = sprintf('%.3f', $contentRight);

foreach ($matches[1] as $i => $stream) {
    $decoded = @gzuncompress($stream) ?: @gzinflate(substr($stream, 2)) ?: $stream;
    if (! str_contains($decoded, $leftPattern)) {
        continue;
    }

    preg_match('/' . preg_quote($leftPattern, '/') . '\s+([\d.+-]+)\s+m\s+' . preg_quote($rightPattern, '/') . '/m', $decoded, $line);
    preg_match('/BT\s+' . preg_quote($leftPattern, '/') . '\s+([\d.+-]+)\s+Td/m', $decoded, $text);

    if ($line === [] && $text === []) {
        continue;
    }

    $topFromLine = $line !== [] ? $pageHeight - (float) $line[1] : null;
    $topFromText = $text !== [] ? $pageHeight - (float) $text[1] : null;

    echo sprintf(
        "Content page %d: left=%.2fin right=%.2fin top(line)=%s top(text)=%s\n",
        $i + 1,
        $expected['left'] / 72,
        $expected['right'] / 72,
        $topFromLine !== null ? sprintf('%.2fin', $topFromLine / 72) : 'n/a',
        $topFromText !== null ? sprintf('%.2fin', $topFromText / 72) : 'n/a'
    );
}

echo sprintf(
    "Target margins: top/bottom=%.0fpt (~%.2fin), left/right=%.0fpt (~%.2fin)\n",
    $expected['top'],
    $expected['top'] / 72,
    $expected['left'],
    $expected['left'] / 72
);
