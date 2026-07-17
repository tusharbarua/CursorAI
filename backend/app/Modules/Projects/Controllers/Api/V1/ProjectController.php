<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Requests\AdvanceProjectStageRequest;
use App\Modules\Projects\Requests\StoreProjectRequest;
use App\Modules\Projects\Requests\UpdateProjectRequest;
use App\Modules\Projects\Services\ProjectService;
use App\Repositories\Contracts\ProjectRepositoryInterface;
use App\Support\ProjectWorkflowAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends ApiController
{
    public function __construct(
        protected ProjectRepositoryInterface $projects,
        protected ProjectService $projectService
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $data = $this->projectService->dashboard($request->user()->organization_id);

        return $this->success($data);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'status',
            'current_stage',
            'customer_id',
            'search',
            'expense_access',
            'created_by',
        ]);

        if ($request->filled('expense_access')) {
            $filters['expense_user'] = $request->user();
        }

        $paginator = $this->projects->paginate(
            $filters,
            (int) $request->get('per_page', 25)
        );

        return $this->paginated($paginator->through(fn ($p) => new ProjectResource($p)));
    }

    public function show(Project $project): JsonResponse
    {
        return $this->success(new ProjectResource($this->projectService->loadFull($project)));
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $payload['created_by'] = $request->user()->id;
        $payload['organization_id'] = $request->user()->organization_id;

        $project = $this->projects->create($payload);
        $this->projectService->seedDefaultStages($project);

        return $this->created(new ProjectResource($project->load(['customer', 'creator.roles'])));
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $project = $this->projects->update($project, $request->validated());

        return $this->success(new ProjectResource($project->load('customer')));
    }

    public function destroy(Project $project): JsonResponse
    {
        $project->delete();

        return $this->success(null, 'Project deleted');
    }

    public function financials(Project $project): JsonResponse
    {
        return $this->success($this->projectService->financialSummary($project));
    }

    public function advanceStage(AdvanceProjectStageRequest $request, Project $project): JsonResponse
    {
        try {
            $project = $this->projectService->advanceStage(
                $project,
                $request->user()->id,
                $request->validated('comments')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(new ProjectResource($project), 'Stage advanced');
    }

    public function activityTimeline(Project $project): JsonResponse
    {
        return $this->success($this->projectService->activityTimeline($project));
    }

    public function dashboardSummary(Request $request, Project $project): JsonResponse
    {
        $summary = $this->projectService->dashboardSummary($project);

        if (! ProjectWorkflowAuthorization::canViewBomCosting($request->user())) {
            unset($summary['profitability']);
            if (isset($summary['financial_summary'])) {
                $summary['financial_summary'] = array_diff_key(
                    $summary['financial_summary'],
                    array_flip(['quotation_total'])
                );
            }
        }

        return $this->success($summary);
    }

    public function profitability(Request $request, Project $project): JsonResponse
    {
        if (! ProjectWorkflowAuthorization::canViewBomCosting($request->user())) {
            return $this->error('Profitability analysis is restricted.', 403);
        }

        return $this->success($this->projectService->profitabilityAnalysis($project));
    }

    public function complete(Request $request, Project $project): JsonResponse
    {
        if (! ProjectWorkflowAuthorization::canCompleteProject($request->user())) {
            return $this->error('Only Super Admin or Director can complete projects.', 403);
        }

        try {
            $project = $this->projectService->completeProject($project, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new ProjectResource($project), 'Project completed');
    }
}
