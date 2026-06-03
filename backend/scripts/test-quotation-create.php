<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Modules\Core\Models\User::query()
    ->where('is_active', true)
    ->whereHas('roles', fn ($q) => $q->where('name', 'sales'))
    ->first();

if (! $user) {
    fwrite(STDERR, "No active sales user found.\n");
    exit(1);
}

$service = app(App\Modules\Sales\Services\QuotationService::class);

$quotation = $service->create($user->organization_id, $user->id, [
    'title' => 'Sales create smoke test ' . now()->format('His'),
    'status' => 'draft',
    'guest_name' => 'Smoke Test Customer',
    'quotation_date' => now()->toDateString(),
    'lines' => [
        [
            'description' => 'Test line',
            'quantity' => 1,
            'unit' => 'Pcs',
            'unit_price' => 1000,
        ],
    ],
]);

echo "OK quotation={$quotation->quotation_number} id={$quotation->id}\n";
