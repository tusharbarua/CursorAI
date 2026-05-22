<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class DeliveryChallanResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'challan_number' => $this->challan_number,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer'),
            'sales_order_id' => $this->sales_order_id,
            'project_id' => $this->project_id,
            'project' => $this->whenLoaded('project'),
            'invoice_id' => $this->invoice_id,
            'invoice' => $this->whenLoaded('invoice'),
            'quotation_id' => $this->quotation_id,
            'quotation' => $this->whenLoaded('quotation'),
            'challan_date' => $this->challan_date?->format('Y-m-d'),
            'status' => $this->status,
            'vehicle_no' => $this->vehicle_no,
            'driver_name' => $this->driver_name,
            'received_by_name' => $this->received_by_name,
            'delivery_address' => $this->delivery_address,
            'notes' => $this->notes,
            'dispatched_by' => $this->dispatched_by,
            'dispatcher' => $this->whenLoaded('dispatcher'),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'signature_notes' => $this->signature_notes,
            'lines' => $this->whenLoaded('lines'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
