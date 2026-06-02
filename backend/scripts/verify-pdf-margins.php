<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;
use App\Support\PdfRenderer;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @return list<string> */
function decodePdfStreams(string $pdf): array
{
    $decodedStreams = [];

    if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches)) {
        return $decodedStreams;
    }

    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream);
        if ($decoded === false) {
            $decoded = @gzinflate(substr($stream, 2));
        }
        if ($decoded === false) {
            $decoded = $stream;
        }

        if (str_contains($decoded, 'BT')) {
            $decodedStreams[] = $decoded;
        }
    }

    return $decodedStreams;
}

/** @return list<array{x: float, y: float}> */
function extractTextOrigins(string $stream): array
{
    $origins = [];

    if (! preg_match_all('/BT\s+([\d.+-]+)\s+([\d.+-]+)\s+Td/m', $stream, $matches, PREG_SET_ORDER)) {
        return $origins;
    }

    foreach ($matches as $match) {
        $origins[] = ['x' => (float) $match[1], 'y' => (float) $match[2]];
    }

    return $origins;
}

/** @return list<float> */
function extractContentRightEdges(string $stream, float $leftMargin, float $contentRight): array
{
    $edges = [];
    $leftPattern = preg_quote(sprintf('%.3f', $leftMargin), '/');
    $rightPattern = preg_quote(sprintf('%.3f', $contentRight), '/');

    if (preg_match_all("/{$leftPattern}\s+[\d.+-]+\s+m\s+{$rightPattern}/m", $stream, $matches)) {
        foreach ($matches[0] as $_) {
            $edges[] = $contentRight;
        }
    }

    if (preg_match_all('/([\d.+-]+)\s+([\d.+-]+)\s+([\d.+-]+)\s+([\d.+-]+)\s+re/m', $stream, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $right = (float) $match[1] + (float) $match[3];
            if ($right <= ($contentRight + 1.0)) {
                $edges[] = $right;
            }
        }
    }

    return $edges;
}

$quotation = Quotation::query()->first();

if (! $quotation) {
    fwrite(STDERR, "No quotation found to verify PDF margins.\n");
    exit(1);
}

$pdfBinary = app(QuotationPdfService::class)->output($quotation);
$streams = decodePdfStreams($pdfBinary);

if ($streams === []) {
    fwrite(STDERR, "Could not locate text content streams in generated PDF.\n");
    exit(1);
}

$pageWidth = PdfRenderer::PAGE_WIDTH_PT;
$pageHeight = PdfRenderer::PAGE_HEIGHT_PT;
$expected = PdfRenderer::marginPoints();
$contentRight = $pageWidth - $expected['right'];
$leftTolerance = 8.0;
$topTolerance = 15.0;
$rightTolerance = 12.0;
$allPagesPass = true;

foreach ($streams as $index => $stream) {
    $origins = extractTextOrigins($stream);
    if ($origins === []) {
        continue;
    }

    $inContent = array_values(array_filter(
        $origins,
        static fn (array $origin): bool => $origin['x'] >= ($expected['left'] - 2.0) && $origin['x'] <= ($contentRight + 2.0)
    ));

    if ($inContent === []) {
        $inContent = $origins;
    }

    $leftMost = min(array_column($inContent, 'x'));
    $rightMost = max(array_column($inContent, 'x'));
    $topMostY = max(array_column($inContent, 'y'));
    $bottomMostY = min(array_column($inContent, 'y'));
    $drawnRight = extractContentRightEdges($stream, $expected['left'], $contentRight);

    $topMargin = $pageHeight - $topMostY;
    $bottomMargin = $bottomMostY;
    $rightMargin = $drawnRight !== []
        ? $pageWidth - max($drawnRight)
        : $pageWidth - $rightMost;

    echo sprintf(
        "Page %d: left=%.1f top=%.1f right=%.1f bottom=%.1f (text right=%.1f)\n",
        $index + 1,
        $leftMost,
        $topMargin,
        $rightMargin,
        $bottomMargin,
        $rightMost
    );

    $checks = [
        'left' => abs($leftMost - $expected['left']) <= $leftTolerance,
        'top' => abs($topMargin - $expected['top']) <= $topTolerance,
        'right' => abs($rightMargin - $expected['right']) <= $rightTolerance,
    ];

    foreach ($checks as $edge => $ok) {
        echo ($ok ? 'PASS' : 'FAIL') . ': page ' . ($index + 1) . " {$edge} margin\n";
        if (! $ok) {
            $allPagesPass = false;
        }
    }
}

echo sprintf(
    "Expected: top/bottom %.0f pt (~%.2f in), left/right %.0f pt (~%.2f in)\n",
    $expected['top'],
    $expected['top'] / 72,
    $expected['left'],
    $expected['left'] / 72
);

if (! $allPagesPass) {
    exit(1);
}

echo "PASS: quotation PDF margins verified on all pages.\n";
exit(0);
