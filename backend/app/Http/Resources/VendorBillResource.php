<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class VendorBillResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bill_number' => $this->bill_number,
            'supplier_invoice_no' => $this->supplier_invoice_no,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier'),
            'purchase_order_id' => $this->purchase_order_id,
            'purchase_order' => $this->whenLoaded('purchaseOrder'),
            'goods_received_note_id' => $this->goods_received_note_id,
            'goods_received_note' => $this->whenLoaded('goodsReceivedNote'),
            'bill_date' => $this->bill_date?->format('Y-m-d'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'status' => $this->status,
            'subtotal' => (float) $this->subtotal,
            'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => (float) $this->vat_amount,
            'vat_inclusive' => $this->vat_inclusive,
            'ait_amount' => (float) $this->ait_amount,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'balance_amount' => (float) $this->balance_amount,
            'currency' => $this->currency,
            'journal_entry_id' => $this->journal_entry_id,
            'journal_entry' => $this->whenLoaded('journalEntry'),
            'days_overdue' => $this->daysOverdue(),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'lines' => $this->whenLoaded('lines'),
            'payments' => VendorBillPaymentResource::collection($this->whenLoaded('payments')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
