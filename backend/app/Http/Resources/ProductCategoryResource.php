<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProductCategoryResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'code' => $this->code,
            'name' => $this->name,
            'solar_category' => $this->solar_category,
            'is_active' => $this->is_active,
            'parent' => $this->whenLoaded('parent'),
            'children' => $this->whenLoaded('children'),
        ];
    }
}
