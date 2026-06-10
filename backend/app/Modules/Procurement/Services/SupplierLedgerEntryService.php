<?php

namespace App\Modules\Procurement\Services;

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

    /**
     * @return array{0: float, 1: float}
     */
    public function resolveAmounts(string $entryType, float $amount): array
    {
        $amount = round(abs($amount), 4);

        return match ($entryType) {
            SupplierLedgerEntry::ENTRY_SUPPLIER_DUE => [$amount, 0.0],
            SupplierLedgerEntry::ENTRY_PAYMENT_MADE,
            SupplierLedgerEntry::ENTRY_ADVANCE_PAID => [0.0, $amount],
            default => abort(422, "Unsupported supplier ledger entry type [{$entryType}]."),
        };
    }

    public function labelForEntryType(string $entryType): string
    {
        return match ($entryType) {
            SupplierLedgerEntry::ENTRY_PAYMENT_MADE => 'Payment made',
            SupplierLedgerEntry::ENTRY_SUPPLIER_DUE => 'Supplier due',
            SupplierLedgerEntry::ENTRY_ADVANCE_PAID => 'Advance paid',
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
