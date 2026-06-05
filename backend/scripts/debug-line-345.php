<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$l = App\Modules\Sales\Models\QuotationLine::with('product')->find(345);
echo json_encode($l->specifications, JSON_PRETTY_PRINT) . PHP_EOL;
echo 'pricing=' . ($l->product->pricing_method ?? 'null') . PHP_EOL;
