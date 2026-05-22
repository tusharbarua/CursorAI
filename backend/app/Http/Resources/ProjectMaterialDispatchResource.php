<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProjectMaterialDispatchResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse'),
            'delivery_challan_id' => $this->delivery_challan_id,
            'dispatch_number' => $this->dispatch_number,
            'dispatch_date' => $this->dispatch_date?->format('Y-m-d'),
            'status' => $this->status,
            'received_by_name' => $this->received_by_name,
            'received_at' => $this->received_at?->toIso8601String(),
            'signature_notes' => $this->signature_notes,
            'dispatcher' => $this->whenLoaded('dispatcher'),
            'items' => $this->whenLoaded('items'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
