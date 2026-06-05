<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class QuotationCostingLineResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quotation_line_id' => $this->quotation_line_id,
            'sort_order' => $this->sort_order,
            'item_name' => $this->item_name,
            'quantity' => (float) $this->quantity,
            'unit' => $this->unit,
            'unit_cost' => (float) $this->unit_cost,
            'total_cost' => (float) $this->total_cost,
            'source' => $this->source,
        ];
    }
}
