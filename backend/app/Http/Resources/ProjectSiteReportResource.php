<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProjectSiteReportResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'report_type' => $this->report_type,
            'report_date' => $this->report_date?->format('Y-m-d'),
            'engineer_id' => $this->engineer_id,
            'engineer' => $this->whenLoaded('engineer'),
            'progress_percent' => $this->progress_percent,
            'notes' => $this->notes,
            'photos' => $this->photos,
            'checklist' => $this->checklist,
            'weather' => $this->weather,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
