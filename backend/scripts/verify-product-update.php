<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Modules\Core\Models\User::query()->where('email', 'admin@alektra.com.bd')->first();
$product = App\Modules\Inventory\Models\Product::query()->first();
$token = $user->createToken('verify')->plainTextToken;

$payload = json_encode([
    'name' => $product->name,
    'description' => 'Admin edit verified at ' . now()->toIso8601String(),
    'specifications' => ['brand' => 'Longi', 'model' => 'Test'],
    'tax_category' => 'standard',
    'is_active' => true,
    'track_serial' => false,
    'track_batch' => true,
    'unit' => 'pcs',
    'standard_cost' => 12500,
    'selling_price' => 14500,
    'vat_rate' => 15,
    'reorder_level' => 20,
    'minimum_stock' => 10,
], JSON_THROW_ON_ERROR);

$request = Illuminate\Http\Request::create(
    '/api/v1/inventory/products/' . $product->id,
    'PUT',
    [],
    [],
    [],
    ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
    $payload
);

$response = $kernel->handle($request);
echo $response->getStatusCode() === 200 ? "PASS: admin product update\n" : "FAIL: {$response->getStatusCode()}\n";
echo $response->getContent() . PHP_EOL;
$user->tokens()->delete();
