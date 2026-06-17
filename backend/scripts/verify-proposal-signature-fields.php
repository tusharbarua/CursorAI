<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\QuotationProposalSignature;

$template = QuotationTemplate::query()->where('is_default', true)->first()
    ?? QuotationTemplate::query()->first();

if (! $template) {
    echo "No template found\n";
    exit(1);
}

$styling = $template->styling ?? [];
$styling['proposal_signature_name'] = 'Jane Doe';
$styling['proposal_signature_phone'] = '+880 1234 567890';
$styling['proposal_signature_email'] = 'jane@alektra.com';
$styling['proposal_signature_website'] = 'www.alektra.com';
$template->update(['styling' => $styling]);

$resolved = QuotationProposalSignature::resolve($template->fresh());
$html = view('pdf.partials.quotation-proposal-signature', [
    'proposalSignature' => $resolved,
])->render();

echo "Resolved name: {$resolved['name']}\n";
echo "Resolved phone: {$resolved['phone']}\n";
echo "Contains name in HTML: " . (str_contains($html, 'Jane Doe') ? 'yes' : 'no') . "\n";
echo "Contains phone in HTML: " . (str_contains($html, '+880 1234 567890') ? 'yes' : 'no') . "\n";

$styling['proposal_signature_website'] = '';
$template->update(['styling' => $styling]);
$emptyWebsite = QuotationProposalSignature::resolve($template->fresh());
$htmlEmpty = view('pdf.partials.quotation-proposal-signature', [
    'proposalSignature' => $emptyWebsite,
])->render();
echo "Empty website line count: " . substr_count($htmlEmpty, 'proposal-signature-designation') . "\n";
echo "Website blank line present: " . (preg_match('/>\s*<\/div>\s*<div class="proposal-signature-designation">\s*<\/div>/', $htmlEmpty) ? 'yes' : 'no') . "\n";
