<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Modules\Core\Models\User::query()
    ->where('email', 'project.ctg@alektraepc.com')
    ->with('roles')
    ->first();

if (! $user) {
    echo "User not found\n";
    exit(1);
}

echo 'id=' . $user->id . ' name=' . $user->name . PHP_EOL;
echo 'roles=' . json_encode($user->roles->pluck('name')->values()->all()) . PHP_EOL;
echo 'has_financial=' . ($user->has_financial_access ? 'Y' : 'N') . PHP_EOL;
echo 'perms=' . $user->getAllPermissions()->count() . PHP_EOL;
echo 'has reporting.dashboard.view=' . ($user->can('reporting.dashboard.view') ? 'Y' : 'N') . PHP_EOL;
echo 'has sales.customers.view=' . ($user->can('sales.customers.view') ? 'Y' : 'N') . PHP_EOL;
