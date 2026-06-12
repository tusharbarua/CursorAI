<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Modules\Core\Models\User;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\SupplierLedgerEntry;
use App\Modules\Procurement\Services\SupplierLedgerEntryService;

$po = PurchaseOrder::query()->where('status', 'approved')->orderByDesc('id')->first();

if (! $po) {
    echo "FAIL: no approved PO found\n";
    exit(1);
}

$user = User::query()->first();
$ledgerService = app(SupplierLedgerEntryService::class);

SupplierLedgerEntry::query()
    ->where('source_type', SupplierLedgerEntry::SOURCE_PO)
    ->where('source_id', $po->id)
    ->delete();

$entry = $ledgerService->recordPurchaseOrderApproval($po, $user->id);
$duplicate = $ledgerService->recordPurchaseOrderApproval($po, $user->id);

$count = SupplierLedgerEntry::query()
    ->where('source_type', SupplierLedgerEntry::SOURCE_PO)
    ->where('source_id', $po->id)
    ->count();

$pass = $entry
    && $duplicate
    && $entry->id === $duplicate->id
    && $entry->entry_type === SupplierLedgerEntry::ENTRY_PO_APPROVED
    && (float) $entry->credit === round((float) $po->total_amount, 4)
    && (float) $entry->debit === 0.0
    && $entry->reference === $po->po_number
    && $entry->description === 'Purchase Order Approved'
    && $count === 1;

echo ($pass ? 'PASS' : 'FAIL')
    . ": PO {$po->po_number} credit {$entry?->credit}, entries {$count}\n";

exit($pass ? 0 : 1);
