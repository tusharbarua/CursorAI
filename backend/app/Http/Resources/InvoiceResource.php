<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class InvoiceResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'revision_number' => $this->revision_number,
            'invoice_type' => $this->invoice_type,
            'billing_milestone' => $this->billing_milestone,
            'mushak_challan_no' => $this->mushak_challan_no,
            'status' => $this->status,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer'),
            'quotation_id' => $this->quotation_id,
            'quotation' => $this->whenLoaded('quotation'),
            'parent_invoice_id' => $this->parent_invoice_id,
            'parent_invoice' => $this->whenLoaded('parentInvoice'),
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project'),
            'sales_order_id' => $this->sales_order_id,
            'quotation_template_id' => $this->quotation_template_id,
            'template' => $this->whenLoaded('template'),
            'invoice_date' => $this->invoice_date?->format('Y-m-d'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'payment_type' => $this->payment_type,
            'subtotal' => (float) $this->subtotal,
            'discount_amount' => (float) $this->discount_amount,
            'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => (float) $this->vat_amount,
            'ait_amount' => (float) $this->ait_amount,
            'vat_type' => $this->vat_type,
            'vat_inclusive' => $this->vat_inclusive,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'balance_amount' => (float) $this->balance_amount,
            'currency' => $this->currency,
            'verification_code' => $this->verification_code,
            'journal_entry_id' => $this->journal_entry_id,
            'journal_entry' => $this->whenLoaded('journalEntry'),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'delivery_challan_id' => $this->delivery_challan_id,
            'delivery_challan' => $this->whenLoaded('deliveryChallan'),
            'credit_note_id' => $this->credit_note_id,
            'debit_note_id' => $this->debit_note_id,
            'credit_notes' => $this->whenLoaded('creditNotes'),
            'debit_notes' => $this->whenLoaded('debitNotes'),
            'notes' => $this->notes,
            'days_overdue' => $this->daysOverdue(),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'lines' => $this->whenLoaded('lines'),
            'payments' => InvoicePaymentResource::collection($this->whenLoaded('payments')),
            'versions' => $this->whenLoaded('versions'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
