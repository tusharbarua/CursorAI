<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class QuotationLineResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quotation_id' => $this->quotation_id,
            'group_id' => $this->group_id,
            'line_number' => $this->line_number,
            'sort_order' => $this->sort_order,
            'item_type' => $this->item_type,
            'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product'),
            'description' => $this->description,
            'specifications' => $this->specifications,
            'is_optional' => $this->is_optional,
            'image_path' => $this->image_path,
            'quantity' => (float) $this->quantity,
            'unit' => $this->unit,
            'unit_price' => (float) $this->unit_price,
            'discount_amount' => (float) $this->discount_amount,
            'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => (float) $this->vat_amount,
            'line_total' => (float) $this->line_total,
            'group' => $this->whenLoaded('group'),
        ];
    }
}
