<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Support\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @return list<array{x: float, y: float}> */
function absoluteBtOrigins(string $pdfBinary): array
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdfBinary, $matches);
    $origins = [];

    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream) ?: @gzinflate(substr($stream, 2)) ?: $stream;
        if (! preg_match_all('/BT\s+([\d.+-]+)\s+([\d.+-]+)\s+Td/m', $decoded, $found, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($found as $match) {
            $origins[] = ['x' => (float) $match[1], 'y' => (float) $match[2]];
        }
    }

    return $origins;
}

function measure(string $label, string $pdfBinary): void
{
    $origins = absoluteBtOrigins($pdfBinary);
    if ($origins === []) {
        echo "{$label}: no BT origins found\n";
        return;
    }

    $pageWidth = 595.28;
    $pageHeight = 841.89;
    $leftMost = min(array_column($origins, 'x'));
    $rightMost = max(array_column($origins, 'x'));
    $topMostY = max(array_column($origins, 'y'));
    $bottomMostY = min(array_column($origins, 'y'));

    echo "{$label}:\n";
    echo sprintf("  left=%.1f top=%.1f right=%.1f bottom=%.1f\n",
        $leftMost,
        $pageHeight - $topMostY,
        $pageWidth - $rightMost,
        $bottomMostY
    );
}

$quotation = Quotation::query()->first();
$quotation->load(['customer', 'template', 'lines', 'itemGroups.lines']);

$viewData = [
    'quotation' => $quotation,
    'template' => $quotation->template,
    'customerName' => $quotation->customer?->name ?? 'Customer',
    'contactPerson' => null,
    'phone' => null,
    'email' => null,
    'address' => null,
    'lines' => $quotation->lines,
    'groups' => $quotation->itemGroups,
    'vatEnabled' => (bool) $quotation->vat_enabled,
    'bankDetails' => [],
    'primaryColor' => '#059669',
    'qrUrl' => null,
];

// @page margins only (no padding wrapper)
$variants = [
    'page margin 1.5in 1in' => '@page { size: A4 portrait; margin: 1.5in 1in 1.5in 1in; } * { margin:0;padding:0; }',
    'page margin 108pt 72pt' => '@page { margin: 108pt 72pt 108pt 72pt; } * { margin:0;padding:0; }',
    'page margin shorthand pt' => '@page { margin-top:108pt;margin-right:72pt;margin-bottom:108pt;margin-left:72pt; } * { margin:0;padding:0; }',
    'body padding 108 72' => '@page{margin:0;} body{padding:108pt 72pt;margin:0;} *{box-sizing:border-box;}',
    'body margin 108 72' => '@page{margin:0;} body{margin:108pt 72pt;} *{box-sizing:border-box;margin:0;padding:0;}',
];

foreach ($variants as $label => $css) {
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' . $css . '</style></head><body><div>Alektra Renewable</div><div style="text-align:right">Solar EPC Proposal</div></body></html>';
    measure($label, PdfRenderer::configure(Pdf::loadHTML($html))->output());
}

measure('current quotation view', PdfRenderer::configure(Pdf::loadView('pdf.quotation', $viewData))->output());

echo "Expected: left/right=72, top/bottom=108\n";
