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
        $paginator = $this->projects->paginate(
            $request->only(['status', 'current_stage', 'customer_id', 'search']),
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
        $project = $this->projects->create($request->validated());
        $this->projectService->seedDefaultStages($project);

        return $this->created(new ProjectResource($project->load('customer')));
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
}
