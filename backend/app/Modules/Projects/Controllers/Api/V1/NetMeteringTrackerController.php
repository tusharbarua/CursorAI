<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\NetMeteringTrackerResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\NetMeteringTrackerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NetMeteringTrackerController extends ApiController
{
    public function __construct(
        protected NetMeteringTrackerService $trackers
    ) {}

    public function show(Project $project): JsonResponse
    {
        $tracker = $this->trackers->getOrCreateForProject($project);

        return $this->success(new NetMeteringTrackerResource($tracker));
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $tracker = $this->trackers->getOrCreateForProject($project);

        $validated = $request->validate([
            'utility_provider' => 'nullable|string|max:100',
            'application_status' => 'nullable|in:not_started,draft,submitted,under_review,survey_scheduled,survey_done,approved,meter_ordered,meter_installed,synchronized,final_approved,rejected',
            'application_submitted_at' => 'nullable|date',
            'survey_date' => 'nullable|date',
            'approval_date' => 'nullable|date',
            'inspection_date' => 'nullable|date',
            'meter_installation_date' => 'nullable|date',
            'synchronization_date' => 'nullable|date',
            'final_approval_date' => 'nullable|date',
            'documents_submitted' => 'nullable|array',
            'next_reminder_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $tracker = $this->trackers->update($tracker, $validated);

        return $this->success(new NetMeteringTrackerResource($tracker));
    }
}
