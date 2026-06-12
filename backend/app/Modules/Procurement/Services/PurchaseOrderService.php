<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Core\Models\User;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderApproval;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\PurchaseOrderVersion;
use App\Modules\Procurement\Models\SupplierQuotation;
use App\Modules\Procurement\Models\VendorBillPayment;
use App\Modules\Sales\Services\QuotationTemplateService;
use App\Services\AuditService;
use App\Support\DocumentSequenceService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PurchaseOrderService
{
    /** @var list<string> */
    protected const BLOCKED_DELETE_STATUSES = ['partial_received', 'received', 'closed'];

    protected const DOWNSTREAM_BLOCK_MESSAGE = 'Purchase Order cannot be deleted because it has downstream transactions. Please reverse dependent transactions first.';

    public function __construct(
        protected QuotationTemplateService $templates,
        protected DocumentSequenceService $sequences,
        protected SupplierLedgerEntryService $supplierLedger
    ) {}

    public function generateNumber(int $organizationId, ?User $generatedBy = null): string
    {
        return $this->sequences->next(
            $organizationId,
            DocumentSequenceService::TYPE_PURCHASE_ORDER,
            null,
            $generatedBy
        );
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->with(['supplier', 'creator']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('po_number', 'ilike', "%{$search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($supplierId = $filters['supplier_id'] ?? null) {
            $query->where('supplier_id', $supplierId);
        }

        if ($projectId = $filters['project_id'] ?? null) {
            $query->where('project_id', $projectId);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            $data['po_number'] = $data['po_number'] ?? $this->generateNumber($organizationId);
            $data['status'] = $data['status'] ?? 'draft';
            $data['revision_number'] = $data['revision_number'] ?? 1;
            $data['verification_code'] = $data['verification_code'] ?? Str::upper(Str::random(12));
            $data['vat_rate'] = 0;
            $data['vat_amount'] = 0;
            $data['vat_inclusive'] = false;

            if (empty($data['quotation_template_id'])) {
                $defaultTemplate = $this->templates->getDefault($organizationId);
                $data['quotation_template_id'] = $defaultTemplate?->id;
            }

            $totals = $this->recalculateFromLines($lines, $data);
            $data = array_merge($data, $totals);

            $po = PurchaseOrder::create($data);
            $this->syncLines($po, $lines);
            $this->updateProductCostsFromLines($organizationId, $lines);

            return $this->loadFull($po);
        });
    }

    public function update(PurchaseOrder $po, array $data): PurchaseOrder
    {
        if (! $po->isEditable()) {
            throw new InvalidArgumentException('Only draft purchase orders can be updated.');
        }

        return DB::transaction(function () use ($po, $data) {
            $lines = $data['lines'] ?? null;
            unset($data['lines']);

            if ($lines !== null) {
                $totals = $this->recalculateFromLines($lines, array_merge($po->toArray(), $data));
                $data = array_merge($data, $totals);
            }

            $po->update($data);

            if ($lines !== null) {
                $this->syncLines($po, $lines);
                $this->updateProductCostsFromLines($po->organization_id, $lines);
            }

            return $this->loadFull($po->fresh());
        });
    }

    public function delete(PurchaseOrder $po, User $user): void
    {
        if (in_array($po->status, self::BLOCKED_DELETE_STATUSES, true)) {
            throw new InvalidArgumentException(
                'Purchase orders with goods receipt activity cannot be deleted.'
            );
        }

        $po->loadMissing('supplier');

        DB::transaction(function () use ($po, $user) {
            if ($po->status !== 'draft') {
                $this->assertNoDownstreamDependencies($po);
            }

            $previousStatus = $po->status;
            $ledgerReversed = $this->supplierLedger->reversePurchaseOrderApproval($po);

            $auditSnapshot = [
                'po_number' => $po->po_number,
                'supplier_id' => $po->supplier_id,
                'supplier_name' => $po->supplier?->name,
                'total_amount' => (float) $po->total_amount,
                'currency' => $po->currency,
                'previous_status' => $previousStatus,
                'deleted_by' => $user->id,
                'deleted_at' => now()->toIso8601String(),
                'ledger_reversal' => $ledgerReversed ? 'completed' : 'not_required',
            ];

            $po->update(['deleted_by' => $user->id]);
            $po->lines()->each(fn (PurchaseOrderLine $line) => $line->delete());
            $po->delete();

            AuditService::logSensitiveAction(
                event: 'purchase_order.deleted',
                module: 'procurement',
                model: $po,
                oldValues: $auditSnapshot,
                description: sprintf(
                    "PO Deleted\nPO: %s\nDeleted By: %s\nAmount: %s %s\nStatus: %s\nLedger Reversal: %s",
                    $po->po_number,
                    $user->name,
                    number_format((float) $po->total_amount, 2),
                    $po->currency,
                    $previousStatus,
                    $ledgerReversed ? 'Completed' : 'Not required'
                ),
            );
        });
    }

    protected function assertNoDownstreamDependencies(PurchaseOrder $po): void
    {
        if ($po->goodsReceivedNotes()->exists()) {
            throw new InvalidArgumentException(self::DOWNSTREAM_BLOCK_MESSAGE);
        }

        if ($po->vendorBills()->exists()) {
            throw new InvalidArgumentException(self::DOWNSTREAM_BLOCK_MESSAGE);
        }

        $hasPayments = VendorBillPayment::query()
            ->whereHas('vendorBill', fn ($query) => $query->where('purchase_order_id', $po->id))
            ->exists();

        if ($hasPayments) {
            throw new InvalidArgumentException(self::DOWNSTREAM_BLOCK_MESSAGE);
        }
    }

    public function createRevision(PurchaseOrder $po, int $userId, ?string $changeSummary = null): PurchaseOrderVersion
    {
        $po = $this->loadFull($po);
        $versionNumber = ($po->versions()->max('version_number') ?? 0) + 1;

        $snapshot = [
            'purchase_order' => $po->toArray(),
            'lines' => $po->lines->toArray(),
            'supplier' => $po->supplier?->toArray(),
        ];

        $version = PurchaseOrderVersion::create([
            'organization_id' => $po->organization_id,
            'purchase_order_id' => $po->id,
            'version_number' => $versionNumber,
            'snapshot' => $snapshot,
            'created_by' => $userId,
            'change_summary' => $changeSummary,
        ]);

        $po->update(['revision_number' => $po->revision_number + 1]);

        return $version->load('creator');
    }

    public function submitForReview(PurchaseOrder $po, int $userId, ?string $comments = null): PurchaseOrder
    {
        if ($po->status !== 'draft') {
            throw new InvalidArgumentException('Only draft purchase orders can be submitted for review.');
        }

        $po->update(['status' => 'pending_approval']);
        $this->recordApproval($po, $userId, 'submitted', $comments);

        return $this->loadFull($po->fresh());
    }

    public function approve(PurchaseOrder $po, int $userId, ?string $comments = null, string $level = 'procurement'): PurchaseOrder
    {
        if (! in_array($po->status, ['pending_approval', 'sent'], true)) {
            throw new InvalidArgumentException('Purchase order must be pending approval or sent to approve.');
        }

        return DB::transaction(function () use ($po, $userId, $comments, $level) {
            $po->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $userId,
            ]);

            $this->recordApproval($po, $userId, 'approved', $comments, $level);

            $approved = $po->fresh();
            $this->supplierLedger->recordPurchaseOrderApproval($approved, $userId);

            return $this->loadFull($approved);
        });
    }

    public function reject(PurchaseOrder $po, int $userId, ?string $comments = null): PurchaseOrder
    {
        if (! in_array($po->status, ['pending_approval', 'sent'], true)) {
            throw new InvalidArgumentException('Purchase order must be pending approval or sent to reject.');
        }

        $po->update([
            'status' => 'draft',
            'approved_at' => null,
            'approved_by' => null,
        ]);

        $this->recordApproval($po, $userId, 'rejected', $comments);

        return $this->loadFull($po->fresh());
    }

    public function requestRevision(PurchaseOrder $po, int $userId, ?string $comments = null): PurchaseOrder
    {
        if (! in_array($po->status, ['pending_approval', 'sent', 'approved'], true)) {
            throw new InvalidArgumentException('Purchase order cannot be sent back for revision in current status.');
        }

        $po->update([
            'status' => 'draft',
            'approved_at' => null,
            'approved_by' => null,
        ]);

        $this->recordApproval($po, $userId, 'revision_requested', $comments);

        return $this->loadFull($po->fresh());
    }

    public function markSent(PurchaseOrder $po, int $userId, ?string $comments = null): PurchaseOrder
    {
        if (! in_array($po->status, ['draft', 'approved', 'pending_approval'], true)) {
            throw new InvalidArgumentException('Purchase order cannot be marked as sent in current status.');
        }

        $po->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->recordApproval($po, $userId, 'sent', $comments);

        return $this->loadFull($po->fresh());
    }

    public function cancel(PurchaseOrder $po, int $userId, ?string $reason = null): PurchaseOrder
    {
        if (in_array($po->status, ['cancelled', 'closed', 'received'], true)) {
            throw new InvalidArgumentException('Purchase order cannot be cancelled in current status.');
        }

        $po->update([
            'status' => 'cancelled',
            'internal_notes' => trim(($po->internal_notes ?? '') . ($reason ? "\nCancelled: {$reason}" : '')),
        ]);

        return $this->loadFull($po->fresh());
    }

    public function refreshReceiveStatus(PurchaseOrder $po): PurchaseOrder
    {
        $po->load('lines');

        if ($po->lines->isEmpty()) {
            return $po;
        }

        $allReceived = true;
        $anyReceived = false;

        foreach ($po->lines as $line) {
            $received = (float) $line->received_quantity;
            $ordered = (float) $line->quantity;

            if ($received > 0) {
                $anyReceived = true;
            }
            if ($received < $ordered) {
                $allReceived = false;
            }
        }

        if ($allReceived && $anyReceived) {
            $status = 'received';
        } elseif ($anyReceived) {
            $status = 'partial_received';
        } else {
            return $po;
        }

        if (! in_array($po->status, ['cancelled', 'closed'], true)) {
            $po->update(['status' => $status]);
        }

        return $po->fresh();
    }

    public function createFromSupplierQuotation(SupplierQuotation $quotation, int $userId, array $overrides = []): PurchaseOrder
    {
        if ($quotation->status === 'rejected') {
            throw new InvalidArgumentException('Cannot create PO from a rejected supplier quotation.');
        }

        return DB::transaction(function () use ($quotation, $userId, $overrides) {
            $quotation->load('lines');

            $lines = $quotation->lines->map(fn ($line) => [
                'product_id' => $line->product_id,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'unit_price' => $line->unit_price,
            ])->all();

            $po = $this->create($quotation->organization_id, $userId, array_merge([
                'supplier_id' => $quotation->supplier_id,
                'supplier_quotation_id' => $quotation->id,
                'purchase_request_id' => $quotation->purchase_request_id,
                'rfq_id' => $quotation->rfq_id,
                'order_date' => now()->toDateString(),
                'expected_delivery_date' => $quotation->delivery_days
                    ? now()->addDays($quotation->delivery_days)->toDateString()
                    : null,
                'payment_terms_days' => $quotation->payment_terms_days,
                'lines' => $lines,
            ], $overrides));

            if (! $quotation->is_selected) {
                $quotation->update(['is_selected' => true, 'status' => 'selected']);
            }

            return $po;
        });
    }

    public function dashboardStats(int $organizationId): array
    {
        $today = now()->startOfDay();
        $dueSoonDate = now()->addDays(7)->startOfDay();

        $pendingApproval = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending_approval')
            ->count();

        $overdueDelivery = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['approved', 'sent', 'partial_received'])
            ->whereNotNull('expected_delivery_date')
            ->where('expected_delivery_date', '<', $today)
            ->count();

        $dueSoon = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['approved', 'sent', 'partial_received'])
            ->whereNotNull('expected_delivery_date')
            ->whereBetween('expected_delivery_date', [$today, $dueSoonDate])
            ->count();

        $openValue = (float) PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['approved', 'sent', 'partial_received'])
            ->sum('total_amount');

        return [
            'pending_approval_count' => $pendingApproval,
            'overdue_delivery_count' => $overdueDelivery,
            'due_soon_count' => $dueSoon,
            'open_po_value' => round($openValue, 4),
        ];
    }

    public function loadFull(PurchaseOrder $po): PurchaseOrder
    {
        return $po->load([
            'supplier', 'project', 'warehouse', 'template', 'supplierQuotation',
            'parentPo', 'lines.product', 'lines.warehouse', 'lines.project',
            'versions.creator', 'approvals.user', 'creator', 'approver',
            'goodsReceivedNotes', 'vendorBills',
        ]);
    }

    protected function syncLines(PurchaseOrder $po, array $lines): void
    {
        $po->lines()->forceDelete();

        $totals = $this->calculatePoTotals($lines, (float) $po->discount_amount);

        foreach ($totals['lines'] as $index => $line) {
            PurchaseOrderLine::create([
                'organization_id' => $po->organization_id,
                'purchase_order_id' => $po->id,
                'warehouse_id' => $line['warehouse_id'] ?? $po->warehouse_id,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'] ?? 1,
                'received_quantity' => $line['received_quantity'] ?? 0,
                'unit' => $line['unit'] ?? 'pcs',
                'expected_delivery_date' => $line['expected_delivery_date'] ?? null,
                'unit_price' => $line['unit_price'] ?? 0,
                'discount_amount' => 0,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'line_total' => $line['line_total'] ?? 0,
                'warranty_months' => $line['warranty_months'] ?? null,
                'warranty_terms' => $line['warranty_terms'] ?? null,
                'procurement_category' => $line['procurement_category'] ?? null,
                'project_id' => $line['project_id'] ?? $po->project_id,
            ]);
        }
    }

    /**
     * Purchase orders use procurement cost only — no VAT on PO totals.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, vat_rate: float, vat_amount: float, total_amount: float}
     */
    protected function calculatePoTotals(array $lines, float $discountAmount = 0): array
    {
        $subtotal = 0.0;
        $calculatedLines = [];

        foreach ($lines as $line) {
            $qty = max(0, (float) ($line['quantity'] ?? 1));
            $unitPrice = max(0, (float) ($line['unit_price'] ?? 0));
            $lineTotal = round($qty * $unitPrice, 4);
            $subtotal += $lineTotal;

            $calculatedLines[] = array_merge($line, [
                'discount_amount' => 0,
                'vat_rate' => 0,
                'vat_amount' => 0,
                'line_total' => $lineTotal,
            ]);
        }

        $subtotal = round($subtotal, 4);
        $totalAmount = max(0, round($subtotal - $discountAmount, 4));

        return [
            'lines' => $calculatedLines,
            'subtotal' => $subtotal,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float, vat_rate: float}
     */
    protected function recalculateFromLines(array $lines, array $poData): array
    {
        $totals = $this->calculatePoTotals($lines, (float) ($poData['discount_amount'] ?? 0));

        return [
            'subtotal' => $totals['subtotal'],
            'vat_rate' => 0,
            'vat_amount' => 0,
            'total_amount' => $totals['total_amount'],
        ];
    }

    /**
     * Update product standard cost from PO unit price. Never touches selling_price.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    protected function updateProductCostsFromLines(int $organizationId, array $lines): void
    {
        foreach ($lines as $line) {
            $productId = $line['product_id'] ?? null;
            $unitPrice = (float) ($line['unit_price'] ?? 0);

            if (! $productId || $unitPrice <= 0) {
                continue;
            }

            Product::query()
                ->where('organization_id', $organizationId)
                ->where('id', $productId)
                ->update(['standard_cost' => $unitPrice]);
        }
    }

    protected function recordApproval(
        PurchaseOrder $po,
        int $userId,
        string $action,
        ?string $comments = null,
        string $level = 'procurement'
    ): PurchaseOrderApproval {
        return PurchaseOrderApproval::create([
            'organization_id' => $po->organization_id,
            'purchase_order_id' => $po->id,
            'user_id' => $userId,
            'action' => $action,
            'approval_level' => $level,
            'comments' => $comments,
        ]);
    }
}
