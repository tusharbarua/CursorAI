<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class PurchaseOrderResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'po_number' => $this->po_number,
            'revision_number' => $this->revision_number,
            'status' => $this->status,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier'),
            'purchase_request_id' => $this->purchase_request_id,
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project'),
            'rfq_id' => $this->rfq_id,
            'supplier_quotation_id' => $this->supplier_quotation_id,
            'supplier_quotation' => $this->whenLoaded('supplierQuotation'),
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse'),
            'quotation_template_id' => $this->quotation_template_id,
            'template' => $this->whenLoaded('template'),
            'parent_po_id' => $this->parent_po_id,
            'parent_po' => $this->whenLoaded('parentPo'),
            'order_date' => $this->order_date?->format('Y-m-d'),
            'expected_delivery_date' => $this->expected_delivery_date?->format('Y-m-d'),
            'subtotal' => (float) $this->subtotal,
            'discount_amount' => (float) $this->discount_amount,
            'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => (float) $this->vat_amount,
            'vat_type' => $this->vat_type,
            'vat_inclusive' => $this->vat_inclusive,
            'total_amount' => (float) $this->total_amount,
            'currency' => $this->currency,
            'terms' => $this->terms,
            'payment_terms' => $this->payment_terms,
            'general_terms' => \App\Support\ProcurementPoTerms::resolveGeneralTerms(
                $this->terms,
                app(\App\Modules\Procurement\Services\ProcurementSettingsService::class)
                    ->getPoGeneralTerms($this->organization_id)
            ),
            'verification_code' => $this->verification_code,
            'internal_notes' => $this->internal_notes,
            'delivery_address' => $this->delivery_address,
            'payment_terms_days' => $this->payment_terms_days,
            'delivery_schedule' => $this->delivery_schedule,
            'approved_by' => $this->approved_by,
            'approver' => $this->whenLoaded('approver'),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'lines' => $this->whenLoaded('lines'),
            'versions' => $this->whenLoaded('versions'),
            'approvals' => $this->whenLoaded('approvals'),
            'goods_received_notes' => $this->whenLoaded('goodsReceivedNotes'),
            'vendor_bills' => $this->whenLoaded('vendorBills'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
