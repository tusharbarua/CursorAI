<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class QuotationCostingResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        if (is_array($this->resource)) {
            return $this->resource;
        }

        return [
            'id' => $this->id,
            'quotation_id' => $this->quotation_id,
            'total_cost' => (float) $this->total_cost,
            'quotation_value' => (float) $this->quotation_value,
            'profit' => (float) $this->profit,
            'profit_margin_percent' => (float) $this->profit_margin_percent,
            'lines' => QuotationCostingLineResource::collection($this->whenLoaded('lines')),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
            ]),
            'updater' => $this->whenLoaded('updater', fn () => [
                'id' => $this->updater?->id,
                'name' => $this->updater?->name,
            ]),
            'is_draft' => false,
        ];
    }
}
