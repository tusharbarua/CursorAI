<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChartOfAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'code' => $this->code,
            'name' => $this->name,
            'root_type' => $this->root_type,
            'account_type' => $this->account_type,
            'is_group' => $this->is_group,
            'is_system' => $this->is_system,
            'is_active' => $this->is_active,
            'currency' => $this->currency,
            'opening_balance' => (float) $this->opening_balance,
            'current_balance' => (float) $this->current_balance,
            'description' => $this->description,
            'sort_order' => $this->sort_order,
            'parent' => $this->whenLoaded('parent', fn () => new self($this->parent)),
            'children' => $this->whenLoaded('children', fn () => self::collection($this->children)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
