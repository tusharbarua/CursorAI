<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = app(QuotationPdfService::class)->output(Quotation::query()->first());
preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);

/** @return list<array{x: float, y: float, text: string}> */
function extractAbsoluteTextPositions(string $stream): array
{
    $positions = [];
    $lines = preg_split('/\r?\n/', $stream) ?: [];

    $inText = false;
    $tm = [1, 0, 0, 1, 0, 0];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === 'BT') {
            $inText = true;
            $tm = [1, 0, 0, 1, 0, 0];
            continue;
        }
        if ($line === 'ET') {
            $inText = false;
            continue;
        }
        if (! $inText) {
            continue;
        }

        if (preg_match('/^1\s+0\s+0\s+1\s+([\d.+-]+)\s+([\d.+-]+)\s+Tm$/', $line, $m)) {
            $tm[4] = (float) $m[1];
            $tm[5] = (float) $m[2];
            continue;
        }

        if (preg_match('/^([\d.+-]+)\s+([\d.+-]+)\s+Td$/', $line, $m)) {
            $tm[4] += (float) $m[1];
            $tm[5] += (float) $m[2];
            continue;
        }

        if (preg_match('/^\[(.+)\]\s*TJ$/', $line, $m)) {
            $positions[] = [
                'x' => $tm[4],
                'y' => $tm[5],
                'text' => substr($m[1], 0, 40),
            ];
        }
    }

    return $positions;
}

$all = [];
foreach ($matches[1] as $stream) {
    $decoded = @gzuncompress($stream) ?: @gzinflate(substr($stream, 2)) ?: $stream;
    $all = array_merge($all, extractAbsoluteTextPositions($decoded));
}

$pageWidth = 595.28;
$pageHeight = 841.89;

usort($all, static fn (array $a, array $b): int => $b['y'] <=> $a['y']);

echo "Top 10 text blocks (by y):\n";
foreach (array_slice($all, 0, 10) as $p) {
    $top = $pageHeight - $p['y'];
    echo sprintf("  x=%.1f y=%.1f top=%.1f pt (%.2f in) %s\n", $p['x'], $p['y'], $top, $top / 72, $p['text']);
}

$leftMost = min(array_column($all, 'x'));
$rightMost = max(array_column($all, 'x'));
$topMostY = max(array_column($all, 'y'));
$bottomMostY = min(array_column($all, 'y'));

echo sprintf("\nLeft-most x: %.2f pt (margin %.2f pt)\n", $leftMost, $leftMost);
echo sprintf("Right-most x: %.2f pt (margin %.2f pt)\n", $rightMost, $pageWidth - $rightMost);
echo sprintf("Top margin: %.2f pt (%.2f in)\n", $pageHeight - $topMostY, ($pageHeight - $topMostY) / 72);
echo sprintf("Bottom margin: %.2f pt (%.2f in)\n", $bottomMostY, $bottomMostY / 72);
