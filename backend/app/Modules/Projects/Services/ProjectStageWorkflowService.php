<?php

namespace App\Modules\Projects\Services;

use App\Modules\Core\Services\NotificationService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectStage;
use App\Modules\Projects\Models\ProjectStageAssignment;
use App\Modules\Projects\Models\ProjectStageComment;
use App\Modules\Projects\Models\ProjectStageLog;
use App\Modules\Projects\Models\ProjectTask;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectStageWorkflowService
{
    public function __construct(
        protected ProjectActivityLogService $activity,
        protected NotificationService $notifications,
        protected ProjectService $projects
    ) {}

    public function updateStage(ProjectStage $stage, array $data, int $userId): ProjectStage
    {
        $allowed = ['status', 'target_date', 'started_at', 'notes', 'completion_notes'];
        $updates = array_intersect_key($data, array_flip($allowed));

        if (isset($updates['status']) && $updates['status'] === 'in_progress' && ! $stage->started_at) {
            $updates['started_at'] = now();
        }

        $stage->update($updates);

        $this->activity->log(
            $stage->project,
            'stage_updated',
            "Stage updated: {$stage->stage_name}",
            $userId,
            ['status' => $stage->status],
            $stage->id
        );

        return $stage->fresh(['assignments.user', 'comments.user', 'tasks.assignee']);
    }

    public function assignMembers(ProjectStage $stage, array $userIds, int $assignedBy): ProjectStage
    {
        return DB::transaction(function () use ($stage, $userIds, $assignedBy) {
            foreach ($userIds as $userId) {
                ProjectStageAssignment::updateOrCreate(
                    [
                        'project_stage_id' => $stage->id,
                        'user_id' => (int) $userId,
                    ],
                    [
                        'organization_id' => $stage->organization_id,
                        'project_id' => $stage->project_id,
                        'assigned_by' => $assignedBy,
                    ]
                );

                $this->notifications->notifyProjectStageAssigned(
                    $stage->organization_id,
                    (int) $userId,
                    [
                        'project_id' => $stage->project_id,
                        'project_code' => $stage->project->project_code,
                        'stage_name' => $stage->stage_name,
                        'assigned_by' => $assignedBy,
                        'href' => "/projects/{$stage->project_id}?tab=stages",
                    ]
                );
            }

            $this->activity->log(
                $stage->project,
                'stage_assigned',
                "Members assigned to {$stage->stage_name}",
                $assignedBy,
                ['user_ids' => $userIds],
                $stage->id
            );

            return $stage->fresh(['assignments.user']);
        });
    }

    public function addComment(ProjectStage $stage, int $userId, string $body): ProjectStageComment
    {
        $comment = ProjectStageComment::create([
            'organization_id' => $stage->organization_id,
            'project_id' => $stage->project_id,
            'project_stage_id' => $stage->id,
            'user_id' => $userId,
            'body' => $body,
        ]);

        $this->activity->log(
            $stage->project,
            'comment_added',
            "Comment on {$stage->stage_name}",
            $userId,
            ['body' => $body],
            $stage->id
        );

        return $comment->load('user');
    }

    public function submitForApproval(ProjectStage $stage, int $userId, ?string $notes = null): ProjectStage
    {
        if (! in_array($stage->status, ['in_progress', 'rejected'], true)) {
            throw new InvalidArgumentException('Stage cannot be submitted for approval in current status.');
        }

        $openTasks = $stage->tasks()
            ->whereNotIn('status', ['completed', 'cancelled', 'done'])
            ->pluck('title');

        if ($openTasks->isNotEmpty()) {
            throw new InvalidArgumentException(
                'Complete all stage tasks before submitting for approval: '.$openTasks->implode(', ')
            );
        }

        $stage->update([
            'status' => 'submitted_for_approval',
            'submitted_at' => now(),
            'completion_notes' => $notes ?? $stage->completion_notes,
        ]);

        $this->activity->log(
            $stage->project,
            'stage_submitted',
            "Stage submitted for approval: {$stage->stage_name}",
            $userId,
            [],
            $stage->id
        );

        $this->notifications->notifyProjectStageSubmitted(
            $stage->organization_id,
            [
                'project_id' => $stage->project_id,
                'project_code' => $stage->project->project_code,
                'stage_name' => $stage->stage_name,
                'href' => "/projects/{$stage->project_id}?tab=stages",
            ],
            $userId
        );

        return $stage->fresh(['assignments.user']);
    }

    public function approveStage(ProjectStage $stage, int $userId, ?string $notes = null): Project
    {
        return DB::transaction(function () use ($stage, $userId, $notes) {
            if ($stage->status !== 'submitted_for_approval') {
                throw new InvalidArgumentException('Stage is not awaiting approval.');
            }

            $stage->update([
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => now(),
                'completed_at' => now(),
                'completed_by' => $userId,
                'completion_notes' => $notes ?? $stage->completion_notes,
            ]);

            $project = $stage->project;
            $definitions = $project->stage_template === 'execution'
                ? ProjectService::EXECUTION_STAGE_DEFINITIONS
                : ProjectService::STAGE_DEFINITIONS;

            $nextNumber = $stage->stage_number + 1;
            $nextDef = collect($definitions)->firstWhere('stage_number', $nextNumber);

            if ($nextDef) {
                $nextStage = $project->stages()->where('stage_number', $nextNumber)->first();
                $nextStage?->update([
                    'status' => 'in_progress',
                    'started_at' => now(),
                ]);

                $project->update([
                    'current_stage' => $nextDef['stage_code'],
                    'stage_number' => $nextNumber,
                ]);
            } else {
                $project->update(['current_stage' => $stage->stage_code]);
            }

            ProjectStageLog::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'project_stage_id' => $stage->id,
                'from_stage' => $stage->stage_code,
                'to_stage' => $nextDef['stage_code'] ?? $stage->stage_code,
                'user_id' => $userId,
                'comments' => $notes,
            ]);

            $this->activity->log(
                $project,
                'stage_approved',
                "Stage approved: {$stage->stage_name}",
                $userId,
                [],
                $stage->id
            );

            $this->notifications->notifyProjectStageApproved(
                $project->organization_id,
                [
                    'project_id' => $project->id,
                    'project_code' => $project->project_code,
                    'stage_name' => $stage->stage_name,
                    'href' => "/projects/{$project->id}?tab=stages",
                ],
                $userId
            );

            return $this->projects->loadFull($this->projects->refreshOperationalStatus($project->fresh()));
        });
    }

    public function completeStageAsAdmin(ProjectStage $stage, int $userId, ?string $notes = null): Project
    {
        if (! in_array($stage->status, ['pending', 'in_progress', 'rejected', 'submitted_for_approval'], true)) {
            throw new InvalidArgumentException(
                "Stage \"{$stage->stage_name}\" cannot be completed while status is {$stage->status}."
            );
        }

        if ($stage->status !== 'submitted_for_approval') {
            $openTasks = $stage->tasks()
                ->whereNotIn('status', ['completed', 'cancelled', 'done'])
                ->pluck('title');

            if ($openTasks->isNotEmpty()) {
                throw new InvalidArgumentException(
                    'Complete all stage tasks before completing this stage: '.$openTasks->implode(', ')
                );
            }

            $stage->update([
                'status' => 'submitted_for_approval',
                'submitted_at' => now(),
                'completion_notes' => $notes ?? $stage->completion_notes,
            ]);
            $stage = $stage->fresh();
        }

        return $this->approveStage($stage, $userId, $notes);
    }

    public function rejectStage(ProjectStage $stage, int $userId, string $reason): ProjectStage
    {
        if ($stage->status !== 'submitted_for_approval') {
            throw new InvalidArgumentException('Stage is not awaiting approval.');
        }

        $stage->update([
            'status' => 'rejected',
            'rejected_by' => $userId,
            'rejected_at' => now(),
            'rejection_reason' => $reason,
        ]);

        $this->activity->log(
            $stage->project,
            'stage_rejected',
            "Stage rejected: {$stage->stage_name}",
            $userId,
            ['reason' => $reason],
            $stage->id
        );

        $this->notifications->notifyProjectStageRejected(
            $stage->organization_id,
            [
                'project_id' => $stage->project_id,
                'project_code' => $stage->project->project_code,
                'stage_name' => $stage->stage_name,
                'reason' => $reason,
                'href' => "/projects/{$stage->project_id}?tab=stages",
            ],
            $userId
        );

        return $stage->fresh(['assignments.user']);
    }

    public function assignTask(ProjectTask $task, int $assignedTo, int $assignedBy): ProjectTask
    {
        $task->update([
            'assigned_to' => $assignedTo,
            'assigned_by' => $assignedBy,
        ]);

        $stage = $task->stage;
        $this->notifications->notifyProjectTaskAssigned(
            $task->organization_id,
            $assignedTo,
            [
                'project_id' => $task->project_id,
                'project_code' => $task->project->project_code,
                'stage_name' => $stage?->stage_name,
                'task_name' => $task->title,
                'assigned_by' => $assignedBy,
                'due_date' => $task->due_date?->format('d-M-Y'),
                'href' => "/projects/{$task->project_id}?tab=tasks",
            ]
        );

        $this->activity->log(
            $task->project,
            'task_assigned',
            "Task assigned: {$task->title}",
            $assignedBy,
            ['task_id' => $task->id, 'assigned_to' => $assignedTo],
            $task->project_stage_id,
            $task->id
        );

        return $task->fresh(['assignee', 'stage']);
    }

    public function markTaskDone(ProjectTask $task, int $userId): ProjectTask
    {
        $task->update([
            'status' => 'completed',
            'progress_percent' => 100,
            'completed_date' => now()->toDateString(),
        ]);

        $this->activity->log(
            $task->project,
            'task_done',
            "Task completed: {$task->title}",
            $userId,
            [],
            $task->project_stage_id,
            $task->id
        );

        $this->notifications->notifyProjectTaskDone(
            $task->organization_id,
            [
                'project_id' => $task->project_id,
                'project_code' => $task->project->project_code,
                'task_name' => $task->title,
                'href' => "/projects/{$task->project_id}?tab=tasks",
            ],
            $userId
        );

        return $task->fresh(['assignee', 'stage']);
    }
}
