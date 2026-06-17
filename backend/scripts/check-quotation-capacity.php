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

echo "id={$q->id} capacity_kw={$q->capacity_kw}\n";
foreach ($q->lines()->with('product.category')->get() as $l) {
    $p = $l->product;
    $cat = $p?->category?->solar_category ?? 'n/a';
    $w = $p?->wattage ?? 'n/a';
    echo "line {$l->id} qty={$l->quantity} product={$p?->name} solar_cat={$cat} wattage={$w}\n";
    echo '  specs=' . json_encode($l->specifications) . "\n";
}

$svc = app(App\Modules\Sales\Services\InstallationPricingService::class);
$lines = $q->lines->map(fn ($l) => [
    'product_id' => $l->product_id,
    'quantity' => $l->quantity,
    'specifications' => $l->specifications,
    'is_optional' => $l->is_optional,
])->all();
$watts = $svc->computeSystemWatts($lines, $q->organization_id, (float) $q->capacity_kw);
echo 'computed watts=' . $watts . ' kWp=' . ($watts / 1000) . "\n";
