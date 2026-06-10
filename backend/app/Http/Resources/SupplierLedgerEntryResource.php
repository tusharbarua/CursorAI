<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class SupplierLedgerEntryResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'entry_type' => $this->entry_type,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'reference' => $this->reference,
            'description' => $this->description,
            'notes' => $this->notes,
            'debit' => (float) $this->debit,
            'credit' => (float) $this->credit,
            'amount' => (float) max($this->debit, $this->credit),
            'is_editable' => $this->source_type === 'MANUAL',
            'created_by' => $this->whenLoaded('createdBy', fn () => [
                'id' => $this->createdBy?->id,
                'name' => $this->createdBy?->name,
            ]),
            'updated_by' => $this->whenLoaded('updatedBy', fn () => [
                'id' => $this->updatedBy?->id,
                'name' => $this->updatedBy?->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
