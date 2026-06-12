<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\SupplierLedgerEntry;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Support\PurchaseOrderAuthorization;

$user = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->first()
    ?? User::query()->first();

if (! PurchaseOrderAuthorization::canDelete($user)) {
    echo "FAIL: test user is not super admin\n";
    exit(1);
}

$po = PurchaseOrder::query()->where('status', 'draft')->orderByDesc('id')->first();

if (! $po) {
    echo "SKIP: no draft PO available\n";
    exit(0);
}

$poNumber = $po->po_number;
$service = app(PurchaseOrderService::class);
$service->delete($po, $user);

$deleted = PurchaseOrder::withTrashed()->find($po->id);
$pass = $deleted
    && $deleted->trashed()
    && $deleted->deleted_by === $user->id
    && ! PurchaseOrder::query()->where('po_number', $poNumber)->exists();

echo ($pass ? 'PASS' : 'FAIL') . ": draft PO {$poNumber} soft deleted\n";

exit($pass ? 0 : 1);
