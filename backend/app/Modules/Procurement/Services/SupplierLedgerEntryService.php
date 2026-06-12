<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Models\SupplierLedgerEntry;
use Illuminate\Support\Facades\DB;

class SupplierLedgerEntryService
{
    public function create(Supplier $supplier, int $organizationId, int $userId, array $data): SupplierLedgerEntry
    {
        return DB::transaction(function () use ($supplier, $organizationId, $userId, $data) {
            [$debit, $credit] = $this->resolveAmounts(
                $data['entry_type'],
                (float) $data['amount']
            );

            return SupplierLedgerEntry::create([
                'organization_id' => $organizationId,
                'supplier_id' => $supplier->id,
                'transaction_date' => $data['transaction_date'],
                'entry_type' => $data['entry_type'],
                'source_type' => SupplierLedgerEntry::SOURCE_MANUAL,
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'] ?? $this->labelForEntryType($data['entry_type']),
                'notes' => $data['notes'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'created_by' => $userId,
                'updated_by' => $userId,
            ])->load(['createdBy:id,name', 'updatedBy:id,name']);
        });
    }

    public function update(SupplierLedgerEntry $entry, int $userId, array $data): SupplierLedgerEntry
    {
        $this->assertEditable($entry);

        return DB::transaction(function () use ($entry, $userId, $data) {
            $entryType = $data['entry_type'] ?? $entry->entry_type;
            $amount = array_key_exists('amount', $data)
                ? (float) $data['amount']
                : (float) max($entry->debit, $entry->credit);

            [$debit, $credit] = $this->resolveAmounts($entryType, $amount);

            $entry->update([
                'transaction_date' => $data['transaction_date'] ?? $entry->transaction_date,
                'entry_type' => $entryType,
                'reference' => array_key_exists('reference', $data) ? $data['reference'] : $entry->reference,
                'description' => array_key_exists('description', $data)
                    ? ($data['description'] ?: $this->labelForEntryType($entryType))
                    : $entry->description,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $entry->notes,
                'debit' => $debit,
                'credit' => $credit,
                'updated_by' => $userId,
            ]);

            return $entry->fresh(['createdBy:id,name', 'updatedBy:id,name']);
        });
    }

    public function delete(SupplierLedgerEntry $entry): void
    {
        $this->assertEditable($entry);
        $entry->delete();
    }

    public function reversePurchaseOrderApproval(PurchaseOrder $po): bool
    {
        return SupplierLedgerEntry::query()
            ->where('source_type', SupplierLedgerEntry::SOURCE_PO)
            ->where('source_id', $po->id)
            ->delete() > 0;
    }

    public function recordPurchaseOrderApproval(PurchaseOrder $po, int $userId): ?SupplierLedgerEntry
    {
        if (! $po->supplier_id) {
            return null;
        }

        $amount = round((float) $po->total_amount, 4);
        if ($amount <= 0) {
            return null;
        }

        $existing = SupplierLedgerEntry::query()
            ->where('source_type', SupplierLedgerEntry::SOURCE_PO)
            ->where('source_id', $po->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $approvalDate = $po->approved_at ?? now();

        return SupplierLedgerEntry::create([
            'organization_id' => $po->organization_id,
            'supplier_id' => $po->supplier_id,
            'transaction_date' => $approvalDate->toDateString(),
            'entry_type' => SupplierLedgerEntry::ENTRY_PO_APPROVED,
            'source_type' => SupplierLedgerEntry::SOURCE_PO,
            'source_id' => $po->id,
            'reference' => $po->po_number,
            'description' => 'Purchase Order Approved',
            'notes' => null,
            'debit' => 0,
            'credit' => $amount,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    /**
     * @return array{0: float, 1: float}
     */
    public function resolveAmounts(string $entryType, float $amount): array
    {
        $amount = round(abs($amount), 4);

        return match ($entryType) {
            SupplierLedgerEntry::ENTRY_SUPPLIER_DUE => [$amount, 0.0],
            SupplierLedgerEntry::ENTRY_PAYMENT_MADE,
            SupplierLedgerEntry::ENTRY_ADVANCE_PAID,
            SupplierLedgerEntry::ENTRY_PO_APPROVED => [0.0, $amount],
            default => abort(422, "Unsupported supplier ledger entry type [{$entryType}]."),
        };
    }

    public function labelForEntryType(string $entryType): string
    {
        return match ($entryType) {
            SupplierLedgerEntry::ENTRY_PAYMENT_MADE => 'Payment made',
            SupplierLedgerEntry::ENTRY_SUPPLIER_DUE => 'Supplier due',
            SupplierLedgerEntry::ENTRY_ADVANCE_PAID => 'Advance paid',
            SupplierLedgerEntry::ENTRY_PO_APPROVED => 'Purchase order approved',
            default => ucfirst(str_replace('_', ' ', $entryType)),
        };
    }

    protected function assertEditable(SupplierLedgerEntry $entry): void
    {
        abort_if(
            $entry->source_type !== SupplierLedgerEntry::SOURCE_MANUAL,
            422,
            'Only manual supplier ledger entries can be modified.'
        );
    }
}
