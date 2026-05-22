<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectSiteReport;

class ProjectSiteReportService
{
    public function listForProject(Project $project, array $filters = []): \Illuminate\Database\Eloquent\Collection
    {
        $query = $project->siteReports()->with('engineer');

        if ($type = $filters['report_type'] ?? null) {
            $query->where('report_type', $type);
        }

        return $query->orderByDesc('report_date')->get();
    }

    public function create(Project $project, array $data): ProjectSiteReport
    {
        return ProjectSiteReport::create(array_merge($data, [
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
        ]));
    }

    public function show(ProjectSiteReport $report): ProjectSiteReport
    {
        return $report->load(['project', 'engineer']);
    }
}
