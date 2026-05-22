<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class InvoicePaymentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'invoice' => $this->whenLoaded('invoice'),
            'payment_number' => $this->payment_number,
            'receipt_number' => $this->receipt_number,
            'payment_date' => $this->payment_date?->format('Y-m-d'),
            'amount' => (float) $this->amount,
            'is_advance' => $this->is_advance,
            'allocated_from_advance' => $this->allocated_from_advance,
            'payment_method' => $this->payment_method,
            'reference_no' => $this->reference_no,
            'bank_account_id' => $this->bank_account_id,
            'journal_entry_id' => $this->journal_entry_id,
            'notes' => $this->notes,
            'received_by' => $this->received_by,
            'received_by_user' => $this->whenLoaded('receivedBy'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
