<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class NetMeteringTrackerResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'utility_provider' => $this->utility_provider,
            'application_status' => $this->application_status,
            'application_submitted_at' => $this->application_submitted_at?->format('Y-m-d'),
            'survey_date' => $this->survey_date?->format('Y-m-d'),
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'inspection_date' => $this->inspection_date?->format('Y-m-d'),
            'meter_installation_date' => $this->meter_installation_date?->format('Y-m-d'),
            'synchronization_date' => $this->synchronization_date?->format('Y-m-d'),
            'final_approval_date' => $this->final_approval_date?->format('Y-m-d'),
            'documents_submitted' => $this->documents_submitted,
            'next_reminder_date' => $this->next_reminder_date?->format('Y-m-d'),
            'notes' => $this->notes,
            'project' => $this->whenLoaded('project'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
