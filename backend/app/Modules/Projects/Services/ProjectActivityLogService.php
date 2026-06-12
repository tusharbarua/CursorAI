<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectActivityLog;

class ProjectActivityLogService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        Project $project,
        string $eventType,
        string $eventLabel,
        ?int $userId = null,
        array $metadata = [],
        ?int $stageId = null,
        ?int $taskId = null,
        ?int $bomId = null
    ): ProjectActivityLog {
        return ProjectActivityLog::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'user_id' => $userId,
            'event_type' => $eventType,
            'event_label' => $eventLabel,
            'metadata' => $metadata ?: null,
            'project_stage_id' => $stageId,
            'project_task_id' => $taskId,
            'project_bom_id' => $bomId,
        ]);
    }

    public function timeline(Project $project, int $limit = 50): array
    {
        return $project->activityLogs()
            ->with(['user', 'stage', 'task', 'bom'])
            ->limit($limit)
            ->get()
            ->all();
    }
}
