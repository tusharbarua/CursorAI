<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;
use Dompdf\Frame;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function dumpTree(Frame $frame, int $depth = 0): void
{
    $node = $frame->get_node();
    $name = $node instanceof DOMElement ? $node->nodeName : '#text';
    $box = $frame->get_content_box();
    echo str_repeat(' ', $depth) . $name . " content=({$box['x']},{$box['y']},{$box['w']},{$box['h']})" . PHP_EOL;
    foreach ($frame->get_children() as $child) {
        dumpTree($child, $depth + 1);
    }
}

$quotation = Quotation::query()->first();
$pdf = app(QuotationPdfService::class)->generate($quotation);
$dompdf = $pdf->getDomPDF();
echo "Before render:\n";
dumpTree($dompdf->getTree()->get_root());
$dompdf->render();
echo "After render:\n";
dumpTree($dompdf->getTree()->get_root());
