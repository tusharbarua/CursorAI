<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProjectTaskResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'milestone_id' => $this->milestone_id,
            'parent_id' => $this->parent_id,
            'depends_on_task_id' => $this->depends_on_task_id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'progress_percent' => $this->progress_percent,
            'priority' => $this->priority,
            'assigned_to' => $this->assigned_to,
            'assignee' => $this->whenLoaded('assignee'),
            'depends_on' => $this->whenLoaded('dependsOn'),
            'subtasks' => ProjectTaskResource::collection($this->whenLoaded('subtasks')),
            'start_date' => $this->start_date?->format('Y-m-d'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'completed_date' => $this->completed_date?->format('Y-m-d'),
            'estimated_hours' => $this->estimated_hours,
            'actual_hours' => $this->actual_hours,
            'checklist' => $this->checklist,
            'attachments' => $this->attachments,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
