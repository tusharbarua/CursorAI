<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectSiteReportResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectSiteReport;
use App\Modules\Projects\Services\ProjectSiteReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectSiteReportController extends ApiController
{
    public function __construct(
        protected ProjectSiteReportService $reports
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $items = $this->reports->listForProject($project, $request->only(['report_type']));

        return $this->success(ProjectSiteReportResource::collection($items));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'report_type' => 'required|in:daily_progress,site_visit,safety_checklist,thermal_inspection,drone_inspection',
            'report_date' => 'required|date',
            'engineer_id' => 'nullable|exists:users,id',
            'progress_percent' => 'nullable|integer|min:0|max:100',
            'notes' => 'nullable|string',
            'photos' => 'nullable|array',
            'checklist' => 'nullable|array',
            'weather' => 'nullable|string|max:100',
        ]);

        $report = $this->reports->create($project, $validated);

        return $this->created(new ProjectSiteReportResource($report->load('engineer')));
    }

    public function show(Project $project, ProjectSiteReport $siteReport): JsonResponse
    {
        if ($siteReport->project_id !== $project->id) {
            return $this->error('Report does not belong to this project.', 404);
        }

        return $this->success(new ProjectSiteReportResource($this->reports->show($siteReport)));
    }
}
