<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class GoodsReceivedNoteResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'grn_number' => $this->grn_number,
            'purchase_order_id' => $this->purchase_order_id,
            'purchase_order' => $this->whenLoaded('purchaseOrder'),
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier'),
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project'),
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse'),
            'vendor_bill_id' => $this->vendor_bill_id,
            'vendor_bill' => $this->whenLoaded('vendorBill'),
            'received_date' => $this->received_date?->format('Y-m-d'),
            'status' => $this->status,
            'notes' => $this->notes,
            'inspection_notes' => $this->inspection_notes,
            'received_by' => $this->received_by,
            'receiver' => $this->whenLoaded('receiver'),
            'items' => $this->whenLoaded('items'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
