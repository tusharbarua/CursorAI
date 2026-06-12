<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\ProjectTaskResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Projects\Services\ProjectStageWorkflowService;
use App\Modules\Projects\Services\ProjectTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectTaskController extends ApiController
{
    public function __construct(
        protected ProjectTaskService $tasks,
        protected ProjectStageWorkflowService $workflow
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $items = $this->tasks->listForProject($project, $request->only(['status', 'assigned_to']));

        return $this->success(ProjectTaskResource::collection($items));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:pending,in_progress,on_hold,completed,cancelled',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'assigned_to' => 'nullable|exists:users,id',
            'milestone_id' => 'nullable|exists:project_milestones,id',
            'project_stage_id' => 'nullable|exists:project_stages,id',
            'parent_id' => 'nullable|exists:project_tasks,id',
            'depends_on_task_id' => 'nullable|exists:project_tasks,id',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'progress_percent' => 'nullable|integer|min:0|max:100',
            'checklist' => 'nullable|array',
        ]);

        $task = $this->tasks->create($project, $validated);

        return $this->created(new ProjectTaskResource($task->load(['assignee', 'subtasks'])));
    }

    public function update(Request $request, Project $project, ProjectTask $task): JsonResponse
    {
        if ($task->project_id !== $project->id) {
            return $this->error('Task does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:pending,in_progress,on_hold,completed,cancelled',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'assigned_to' => 'nullable|exists:users,id',
            'start_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'progress_percent' => 'nullable|integer|min:0|max:100',
            'checklist' => 'nullable|array',
            'attachments' => 'nullable|array',
        ]);

        $task = $this->tasks->update($task, $validated);

        return $this->success(new ProjectTaskResource($task));
    }

    public function destroy(Project $project, ProjectTask $task): JsonResponse
    {
        if ($task->project_id !== $project->id) {
            return $this->error('Task does not belong to this project.', 404);
        }

        try {
            $this->tasks->delete($task);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(null, 'Task deleted');
    }

    public function kanban(Project $project): JsonResponse
    {
        $board = $this->tasks->kanbanBoard($project);

        $formatted = collect($board)->map(fn ($tasks, $status) => [
            'status' => $status,
            'tasks' => ProjectTaskResource::collection($tasks),
        ])->values();

        return $this->success($formatted);
    }

    public function assign(Request $request, Project $project, ProjectTask $task): JsonResponse
    {
        if ($task->project_id !== $project->id) {
            return $this->error('Task does not belong to this project.', 404);
        }

        $validated = $request->validate(['assigned_to' => 'required|exists:users,id']);

        $task = $this->workflow->assignTask($task, (int) $validated['assigned_to'], $request->user()->id);

        return $this->success(new ProjectTaskResource($task), 'Task assigned');
    }

    public function markDone(Request $request, Project $project, ProjectTask $task): JsonResponse
    {
        if ($task->project_id !== $project->id) {
            return $this->error('Task does not belong to this project.', 404);
        }

        $task = $this->workflow->markTaskDone($task, $request->user()->id);

        return $this->success(new ProjectTaskResource($task), 'Task marked done');
    }
}
