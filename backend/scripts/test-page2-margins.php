<?php

declare(strict_types=1);

use App\Support\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function pageTops(string $pdfBinary): void
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBinary, $matches);
    $i = 0;
    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream) ?: @gzinflate(substr($stream, 2)) ?: $stream;
        if (! preg_match_all('/BT\s+([\d.+-]+)\s+([\d.+-]+)\s+Td/m', $decoded, $bt, PREG_SET_ORDER)) {
            continue;
        }
        $ys = array_map(static fn ($m) => (float) $m[2], $bt);
        $top = 841.89 - max($ys);
        echo sprintf("  page stream %d: top=%.1f left=%.1f\n", $i, $top, min(array_column(array_map(static fn ($m) => ['x' => (float) $m[1]], $bt), 'x')));
        $i++;
    }
}

$long = str_repeat('<p>Line of filler text for page break testing.</p>', 80);

$tests = [
    'wrapper padding' => '@page{margin:0;} *{box-sizing:border-box;margin:0;padding:0;} .page-content{padding:108pt 72pt;}',
    'body margin' => '@page{margin:0;} *{box-sizing:border-box;margin:0;padding:0;} body{margin:108pt 72pt;}',
    'body padding' => '@page{margin:0;} *{box-sizing:border-box;margin:0;padding:0;} body{padding:108pt 72pt;}',
];

foreach ($tests as $label => $css) {
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' . $css . '</style></head><body><div class="page-content"><h1>Page One Header</h1>' . $long . '<h1>Page Two Header</h1>' . $long . '</div></body></html>';
    if ($label === 'body margin' || $label === 'body padding') {
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' . $css . '</style></head><body><h1>Page One Header</h1>' . $long . '<h1>Page Two Header</h1>' . $long . '</body></html>';
    }
    echo "{$label}:\n";
    pageTops(PdfRenderer::configure(Pdf::loadHTML($html))->output());
}
