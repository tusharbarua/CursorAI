<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

$quotation = Quotation::query()
    ->whereHas('lines.product.category', fn ($q) => $q->where('code', 'PNL'))
    ->latest()
    ->first();

if (! $quotation) {
    fwrite(STDERR, "No quotation with panel lines found\n");
    exit(1);
}

app(QuotationPdfService::class)->generate($quotation);
$quotation->load([
    'lines.product.category',
    'itemGroups.lines.product.category',
]);

$html = view('pdf.quotation', [
    'quotation' => $quotation,
    'template' => $quotation->template,
    'cover' => ['show' => false],
    'proposalSignature' => null,
    'customerName' => 'Test',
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
    'environmentalImpact' => [],
    'termsIntro' => null,
    'termsClauses' => [],
    'customTermsHtml' => null,
    'plainTerms' => null,
    'warrantyNotes' => null,
    'termsDisclaimer' => null,
    'includeTermsInPdf' => false,
])->render();

$checks = ['line-spec--compact', 'Brand:', 'Watt:', 'line-spec-label'];
foreach ($checks as $check) {
    if (! str_contains($html, $check)) {
        fwrite(STDERR, "FAIL: quotation HTML missing {$check}\n");
        exit(1);
    }
}

if (! preg_match('/<span class="line-spec-label">Brand:<\/span>/', $html)) {
    fwrite(STDERR, "FAIL: bold brand label markup missing\n");
    exit(1);
}

echo 'OK quotation HTML contains panel compact spec block for quotation ' . $quotation->quotation_number . PHP_EOL;
