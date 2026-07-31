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
            'deposit_account_id' => $this->deposit_account_id,
            'deposit_account' => $this->whenLoaded('depositAccount'),
            'bank_account' => $this->whenLoaded('bankAccount'),
            'journal_entry_id' => $this->journal_entry_id,
            'journal_entry' => $this->whenLoaded('journalEntry'),
            'reversed_at' => $this->reversed_at?->toIso8601String(),
            'reversed_by' => $this->reversed_by,
            'reversal_reason' => $this->reversal_reason,
            'reversal_journal_entry_id' => $this->reversal_journal_entry_id,
            'reversal_journal_entry' => $this->whenLoaded('reversalJournalEntry'),
            'is_reversed' => $this->reversed_at !== null,
            'notes' => $this->notes,
            'client_request_id' => $this->client_request_id,
            'received_by' => $this->received_by,
            'received_by_user' => $this->whenLoaded('receivedBy'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
