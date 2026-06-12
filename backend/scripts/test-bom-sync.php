<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\ProjectBomService;
use App\Modules\Solar\Models\ProjectBom;

$user = User::where('email', 'admin@alektra.com.bd')->firstOrFail();
$project = Project::with('boms.lineItems')->findOrFail((int) ($argv[1] ?? 6));
$bom = $project->boms->first();
$service = app(ProjectBomService::class);

try {
    $updated = $service->syncItems($bom, [
        [
            'description' => 'Manual test item',
            'required_quantity' => 2,
            'unit' => 'pcs',
            'remarks' => 'Added via test',
        ],
    ], $user->id);
    echo json_encode([
        'ok' => true,
        'status' => $updated->status,
        'items' => $updated->lineItems->count(),
    ], JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_PRETTY_PRINT) . PHP_EOL;
    exit(1);
}
