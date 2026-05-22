<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class WarehouseResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type,
            'address' => $this->address,
            'district' => $this->district,
            'manager_id' => $this->manager_id,
            'manager' => $this->whenLoaded('manager'),
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
