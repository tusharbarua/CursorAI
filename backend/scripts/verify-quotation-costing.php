<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationCostingService;
use App\Support\QuotationCostingAuthorization;
use Illuminate\Support\Facades\Schema;

$failures = 0;

if (! Schema::hasTable('quotation_costings') || ! Schema::hasTable('quotation_costing_lines')) {
    fwrite(STDERR, "FAIL: costing tables missing — run migrations\n");
    exit(1);
}

$quotation = Quotation::query()->with(['lines.product'])->latest()->first();
if (! $quotation) {
    fwrite(STDERR, "FAIL: no quotation found\n");
    exit(1);
}

$service = app(QuotationCostingService::class);
$default = $service->buildDefaultPayload($quotation);

if (! isset($default['lines']) || $default['lines'] === []) {
    fwrite(STDERR, "FAIL: default costing lines empty\n");
    $failures++;
}

$director = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'director'))->first();
$sales = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'sales'))->first();

if ($director && ! QuotationCostingAuthorization::canView($director)) {
    fwrite(STDERR, "FAIL: director should access costing\n");
    $failures++;
}

if ($sales && QuotationCostingAuthorization::canView($sales)) {
    fwrite(STDERR, "FAIL: sales must not access costing\n");
    $failures++;
}

if ($director) {
    $saved = $service->save($quotation, $default['lines'], $director);
    if ($saved->lines()->count() === 0) {
        fwrite(STDERR, "FAIL: saved costing has no lines\n");
        $failures++;
    }

    $expectedTotal = round(array_sum(array_column($default['lines'], 'total_cost')), 4);
    if ((float) $saved->total_cost !== (float) $expectedTotal) {
        fwrite(STDERR, "FAIL: total cost mismatch saved={$saved->total_cost} expected={$expectedTotal}\n");
        $failures++;
    }

    $quotationValue = (float) ($quotation->total_amount ?? 0);
    $expectedProfit = round($quotationValue - $expectedTotal, 4);
    if ((float) $saved->profit !== (float) $expectedProfit) {
        fwrite(STDERR, "FAIL: profit mismatch\n");
        $failures++;
    }
}

if ($failures > 0) {
    exit(1);
}

echo 'OK quotation costing quotation=' . $quotation->id . ' lines=' . count($default['lines']) . PHP_EOL;
