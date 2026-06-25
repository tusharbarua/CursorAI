<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class ShiftResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'grace_period_minutes' => (int) $this->grace_period_minutes,
            'half_day_threshold_hours' => $this->half_day_threshold_hours !== null ? (float) $this->half_day_threshold_hours : null,
            'working_hours' => (float) $this->working_hours,
            'weekly_off_days' => $this->weekly_off_days,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
