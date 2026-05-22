<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class StockMovementResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'movement_number' => $this->movement_number,
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse'),
            'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product'),
            'movement_type' => $this->movement_type,
            'quantity' => (float) $this->quantity,
            'unit_cost' => (float) $this->unit_cost,
            'total_cost' => (float) $this->total_cost,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'batch_number' => $this->batch_number,
            'serial_number' => $this->serial_number,
            'notes' => $this->notes,
            'journal_entry_id' => $this->journal_entry_id,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator'),
            'movement_at' => $this->movement_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
