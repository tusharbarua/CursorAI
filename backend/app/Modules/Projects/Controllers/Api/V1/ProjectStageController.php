<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectStage;
use App\Modules\Projects\Services\ProjectStageWorkflowService;
use App\Support\ProjectWorkflowAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectStageController extends ApiController
{
    public function __construct(
        protected ProjectStageWorkflowService $workflow
    ) {}

    public function update(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canUpdateStage($request->user(), $project, $stage)) {
            return $this->error('You are not allowed to update this stage.', 403);
        }

        $validated = $request->validate([
            'status' => 'nullable|string|in:pending,in_progress,submitted_for_approval,approved,rejected,blocked',
            'target_date' => 'nullable|date',
            'notes' => 'nullable|string|max:5000',
            'completion_notes' => 'nullable|string|max:5000',
        ]);

        $stage = $this->workflow->updateStage($stage, $validated, $request->user()->id);

        return $this->success($stage);
    }

    public function assign(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveStage($request->user())) {
            return $this->error('Only Super Admin can assign project stage members.', 403);
        }

        $validated = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        $stage = $this->workflow->assignMembers($stage, $validated['user_ids'], $request->user()->id);

        return $this->success($stage, 'Members assigned');
    }

    public function comment(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        $validated = $request->validate(['body' => 'required|string|max:5000']);

        $comment = $this->workflow->addComment($stage, $request->user()->id, $validated['body']);

        return $this->created($comment);
    }

    public function submit(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canUpdateStage($request->user(), $project, $stage)) {
            return $this->error('You are not allowed to submit this stage.', 403);
        }

        $validated = $request->validate(['notes' => 'nullable|string|max:5000']);

        try {
            $stage = $this->workflow->submitForApproval($stage, $request->user()->id, $validated['notes'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($stage, 'Stage submitted for approval');
    }

    public function approve(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveStage($request->user())) {
            return $this->error('Only Super Admin or Director can approve stages.', 403);
        }

        $validated = $request->validate(['notes' => 'nullable|string|max:5000']);

        try {
            $project = $this->workflow->approveStage($stage, $request->user()->id, $validated['notes'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectResource($project), 'Stage approved');
    }

    public function complete(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveStage($request->user())) {
            return $this->error('Only Super Admin or Director can complete stages.', 403);
        }

        $validated = $request->validate(['notes' => 'nullable|string|max:5000']);

        try {
            $project = $this->workflow->completeStageAsAdmin(
                $stage,
                $request->user()->id,
                $validated['notes'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectResource($project), 'Stage completed');
    }

    public function reject(Request $request, Project $project, ProjectStage $stage): JsonResponse
    {
        if ($stage->project_id !== $project->id) {
            return $this->error('Stage does not belong to this project.', 404);
        }

        if (! ProjectWorkflowAuthorization::canApproveStage($request->user())) {
            return $this->error('Only Super Admin or Director can reject stages.', 403);
        }

        $validated = $request->validate(['reason' => 'required|string|max:2000']);

        try {
            $stage = $this->workflow->rejectStage($stage, $request->user()->id, $validated['reason']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($stage, 'Stage rejected');
    }
}
