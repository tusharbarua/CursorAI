<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationService;

$user = User::where('email', 'admin@alektra.com.bd')->firstOrFail();
$service = app(QuotationService::class);

$quotationId = (int) ($argv[1] ?? 26);
$action = $argv[2] ?? 'pending_decision';

$quotation = Quotation::findOrFail($quotationId);

try {
    $result = match ($action) {
        'pending_decision' => $service->markPendingDecision($quotation, $user->id, 'test'),
        'unsold' => $service->markUnsold($quotation, $user->id, 'test'),
        'sold' => $service->markSold($quotation, $user->id),
        'archive' => $service->archive($quotation, $user->id, 'test'),
        default => throw new InvalidArgumentException("Unknown action: {$action}"),
    };
    echo json_encode([
        'ok' => true,
        'action' => $action,
        'quotation_id' => $quotationId,
        'outcome_status' => is_array($result) ? $result['quotation']->outcome_status : $result->outcome_status,
        'project_id' => is_array($result) ? ($result['project']->id ?? null) : null,
    ], JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false,
        'action' => $action,
        'quotation_id' => $quotationId,
        'error' => $e->getMessage(),
        'class' => get_class($e),
    ], JSON_PRETTY_PRINT) . PHP_EOL;
    exit(1);
}
