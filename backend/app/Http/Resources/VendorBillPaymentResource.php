<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class VendorBillPaymentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vendor_bill_id' => $this->vendor_bill_id,
            'vendor_bill' => $this->whenLoaded('vendorBill'),
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier'),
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
            'paid_by' => $this->paid_by,
            'paid_by_user' => $this->whenLoaded('paidBy'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
