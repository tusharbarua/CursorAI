<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class InvoicePaymentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'customer_id' => $this->customer_id,
            'project_id' => $this->project_id,
            'invoice_id' => $this->invoice_id,
            'parent_payment_id' => $this->parent_payment_id,
            'invoice' => $this->whenLoaded('invoice'),
            'customer' => $this->whenLoaded('customer'),
            'project' => $this->whenLoaded('project'),
            'parent_payment' => $this->whenLoaded('parentPayment'),
            'payment_number' => $this->payment_number,
            'receipt_number' => $this->receipt_number,
            'payment_date' => $this->payment_date?->format('Y-m-d'),
            'amount' => (float) $this->amount,
            'unallocated_amount' => $this->unallocated_amount !== null
                ? (float) $this->unallocated_amount
                : null,
            'is_advance' => (bool) $this->is_advance,
            'allocated_from_advance' => (bool) $this->allocated_from_advance,
            'payment_method' => $this->payment_method,
            'reference_no' => $this->reference_no,
            'bank_account_id' => $this->bank_account_id,
            'journal_entry_id' => $this->journal_entry_id,
            'journal_entry' => $this->whenLoaded('journalEntry'),
            'notes' => $this->notes,
            'client_request_id' => $this->client_request_id,
            'received_by' => $this->received_by,
            'received_by_user' => $this->whenLoaded('receivedBy'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
