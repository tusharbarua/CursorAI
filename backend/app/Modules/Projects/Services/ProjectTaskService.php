<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectTaskService
{
    public function listForProject(Project $project, array $filters = []): \Illuminate\Database\Eloquent\Collection
    {
        $query = $project->tasks()->with(['assignee', 'milestone', 'dependsOn', 'subtasks']);

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($assignedTo = $filters['assigned_to'] ?? null) {
            $query->where('assigned_to', $assignedTo);
        }

        return $query->orderBy('sort_order')->orderBy('id')->get();
    }

    public function create(Project $project, array $data): ProjectTask
    {
        return ProjectTask::create(array_merge($data, [
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'status' => $data['status'] ?? 'pending',
            'progress_percent' => $data['progress_percent'] ?? 0,
        ]));
    }

    public function update(ProjectTask $task, array $data): ProjectTask
    {
        $task->update($data);

        if (isset($data['progress_percent']) && (int) $data['progress_percent'] >= 100) {
            $task->update([
                'status' => 'completed',
                'completed_date' => now()->toDateString(),
            ]);
        }

        return $task->fresh(['assignee', 'milestone', 'dependsOn', 'subtasks']);
    }

    public function delete(ProjectTask $task): void
    {
        if ($task->subtasks()->exists()) {
            throw new InvalidArgumentException('Remove subtasks before deleting this task.');
        }

        $task->delete();
    }

    public function kanbanBoard(Project $project): array
    {
        $tasks = $project->tasks()
            ->whereNull('parent_id')
            ->with(['assignee', 'subtasks.assignee'])
            ->orderBy('sort_order')
            ->get();

        $columns = ['pending', 'in_progress', 'on_hold', 'completed', 'cancelled'];
        $board = [];

        foreach ($columns as $status) {
            $board[$status] = $tasks->where('status', $status)->values();
        }

        return $board;
    }

    public function updateProgress(ProjectTask $task, int $progressPercent): ProjectTask
    {
        return DB::transaction(function () use ($task, $progressPercent) {
            $progressPercent = max(0, min(100, $progressPercent));

            $updates = ['progress_percent' => $progressPercent];

            if ($progressPercent >= 100) {
                $updates['status'] = 'completed';
                $updates['completed_date'] = now()->toDateString();
            } elseif ($task->status === 'pending' && $progressPercent > 0) {
                $updates['status'] = 'in_progress';
            }

            $task->update($updates);

            return $task->fresh(['assignee', 'subtasks']);
        });
    }
}
