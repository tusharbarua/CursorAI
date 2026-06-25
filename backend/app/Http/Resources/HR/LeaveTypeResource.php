<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class LeaveTypeResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'annual_allocation' => (float) $this->annual_allocation,
            'carry_forward_allowed' => $this->carry_forward_allowed,
            'max_carry_forward' => $this->max_carry_forward !== null ? (float) $this->max_carry_forward : null,
            'is_paid' => $this->is_paid,
            'is_active' => $this->is_active,
        ];
    }
}
