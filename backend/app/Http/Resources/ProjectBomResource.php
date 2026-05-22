<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProjectBomResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'quotation_id' => $this->quotation_id,
            'version' => $this->version,
            'status' => $this->status,
            'estimated_cost' => $this->estimated_cost,
            'actual_cost' => $this->actual_cost,
            'items' => $this->items,
            'line_items' => $this->whenLoaded('lineItems'),
            'quotation' => $this->whenLoaded('quotation'),
            'creator' => $this->whenLoaded('creator'),
            'approver' => $this->whenLoaded('approver'),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
