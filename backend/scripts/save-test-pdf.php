<?php

declare(strict_types=1);

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationPdfService;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$quotation = Quotation::query()->first();
$path = storage_path('app/verify-quotation-margins.pdf');
file_put_contents($path, app(QuotationPdfService::class)->output($quotation));
echo "Saved: {$path}\n";
