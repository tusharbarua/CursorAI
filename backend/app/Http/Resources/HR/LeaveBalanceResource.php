<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class LeaveBalanceResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
            'leave_type_id' => $this->leave_type_id,
            'leave_type' => new LeaveTypeResource($this->whenLoaded('leaveType')),
            'year' => (int) $this->year,
            'allocated' => (float) $this->allocated,
            'used' => (float) $this->used,
            'carried_forward' => (float) $this->carried_forward,
            'balance' => (float) $this->balance,
        ];
    }
}
