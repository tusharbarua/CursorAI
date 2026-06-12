<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\ProjectService;

$user = User::where('email', 'admin@alektra.com.bd')->firstOrFail();
$projectId = (int) ($argv[1] ?? 6);
$project = Project::findOrFail($projectId);
$service = app(ProjectService::class);

try {
    $result = $service->advanceStage($project, $user->id, 'test');
    echo json_encode([
        'ok' => true,
        'stage_number' => $result->stage_number,
        'current_stage' => $result->current_stage,
    ], JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
        'class' => get_class($e),
    ], JSON_PRETTY_PRINT) . PHP_EOL;
    exit(1);
}
