<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$number = $argv[1] ?? 'ALR-SP-2026-0023';
$q = App\Modules\Sales\Models\Quotation::where('quotation_number', $number)->first();
if (! $q) {
    echo "Quotation not found: {$number}\n";
    exit(1);
}

if (! $q->isEditable()) {
    echo "Quotation {$number} is not editable (status={$q->status})\n";
    exit(1);
}

$service = app(App\Modules\Sales\Services\QuotationService::class);
$full = $service->loadFull($q);

$payload = $full->toArray();
$payload['lines'] = $full->lines->map(fn ($line) => [
    'id' => $line->id,
    'product_id' => $line->product_id,
    'description' => $line->description,
    'specifications' => $line->specifications,
    'quantity' => (float) $line->quantity,
    'unit' => $line->unit,
    'unit_price' => (float) $line->unit_price,
    'discount_amount' => (float) $line->discount_amount,
    'vat_rate' => (float) $line->vat_rate,
    'is_optional' => (bool) $line->is_optional,
    'item_type' => $line->item_type,
    'sort_order' => $line->sort_order,
])->values()->all();
$payload['solar_summary'] = $full->solar_summary;

$before = (float) $q->capacity_kw;
$updated = $service->update($q, $payload);

echo "Recalculated {$number}\n";
echo "capacity_kw: {$before} -> {$updated->capacity_kw}\n";
echo 'total_amount: ' . $updated->total_amount . "\n";

$mounting = $updated->lines->first(fn ($l) => str_contains((string) $l->description, 'Mounting System'));
if ($mounting) {
    echo "mounting qty: {$mounting->quantity}\n";
}
