<?php

namespace App\Http\Resources;

use App\Support\ProductAuthorization;
use App\Support\PerWattProductPricing;
use Illuminate\Http\Request;

class ProductResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        $canViewCost = ProductAuthorization::canViewCost($request->user());

        $data = [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category'),
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'brand' => $this->brand,
            'model' => $this->model,
            'unit' => $this->unit,
            'pricing_method' => $this->pricing_method ?? PerWattProductPricing::PRICING_METHOD_FIXED,
            'selling_price' => (float) $this->selling_price,
            'vat_rate' => (float) $this->vat_rate,
            'track_serial' => $this->track_serial,
            'track_batch' => $this->track_batch,
            'reorder_level' => (float) $this->reorder_level,
            'minimum_stock' => (float) $this->minimum_stock,
            'wattage' => $this->wattage !== null ? (float) $this->wattage : null,
            'capacity' => $this->capacity !== null ? (float) $this->capacity : null,
            'voltage' => $this->voltage !== null ? (float) $this->voltage : null,
            'current_rating' => $this->current_rating !== null ? (float) $this->current_rating : null,
            'warranty_months' => $this->warranty_months,
            'barcode' => $this->barcode,
            'qr_code' => $this->qr_code,
            'tax_category' => $this->tax_category,
            'default_supplier_id' => $this->default_supplier_id,
            'default_supplier' => $this->whenLoaded('defaultSupplier'),
            'inventory_account_id' => $this->inventory_account_id,
            'is_active' => $this->is_active,
            'specifications' => $this->specifications,
            'image_path' => $this->image_path,
            'datasheet_path' => $this->datasheet_path,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($canViewCost) {
            $data['standard_cost'] = (float) $this->standard_cost;
        }

        return $data;
    }
}
