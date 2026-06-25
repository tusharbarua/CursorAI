<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class EmployeeKpiResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'appraisal_cycle_id' => $this->appraisal_cycle_id,
            'appraisal_cycle' => new AppraisalCycleResource($this->whenLoaded('appraisalCycle')),
            'employee_id' => $this->employee_id,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
            'kpi_name' => $this->kpi_name,
            'target_value' => $this->target_value !== null ? (float) $this->target_value : null,
            'actual_value' => $this->actual_value !== null ? (float) $this->actual_value : null,
            'weight' => (float) $this->weight,
            'score' => $this->score !== null ? (float) $this->score : null,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
