<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class SupplierQuotationResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quotation_number' => $this->quotation_number,
            'rfq_id' => $this->rfq_id,
            'purchase_request_id' => $this->purchase_request_id,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier'),
            'quotation_date' => $this->quotation_date?->format('Y-m-d'),
            'valid_until' => $this->valid_until?->format('Y-m-d'),
            'delivery_days' => $this->delivery_days,
            'warranty_months' => $this->warranty_months,
            'payment_terms_days' => $this->payment_terms_days,
            'subtotal' => (float) $this->subtotal,
            'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => (float) $this->vat_amount,
            'total_amount' => (float) $this->total_amount,
            'vat_inclusive' => $this->vat_inclusive,
            'recommendation_score' => $this->recommendation_score !== null ? (float) $this->recommendation_score : null,
            'status' => $this->status,
            'is_selected' => $this->is_selected,
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'lines' => $this->whenLoaded('lines'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
