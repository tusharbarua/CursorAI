<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Modules\Core\Models\User::query()
    ->where('email', 'project.ctg@alektraepc.com')
    ->first();

$names = $user->getAllPermissions()->pluck('name')->sort()->values()->all();
echo 'count=' . count($names) . PHP_EOL;
echo 'has dashboard view=' . (in_array('reporting.dashboard.view', $names, true) ? 'Y' : 'N') . PHP_EOL;
echo 'first 10=' . json_encode(array_slice($names, 0, 10)) . PHP_EOL;
