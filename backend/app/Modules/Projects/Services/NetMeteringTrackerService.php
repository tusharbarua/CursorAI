<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\NetMeteringTracker;
use App\Modules\Projects\Models\Project;
use Illuminate\Database\Eloquent\Collection;

class NetMeteringTrackerService
{
    public function getOrCreateForProject(Project $project): NetMeteringTracker
    {
        return NetMeteringTracker::firstOrCreate(
            ['project_id' => $project->id],
            [
                'organization_id' => $project->organization_id,
                'application_status' => 'not_started',
            ]
        );
    }

    public function update(NetMeteringTracker $tracker, array $data): NetMeteringTracker
    {
        $tracker->update($data);

        if (isset($data['application_status'])) {
            $tracker->project->update(['net_metering_status' => $data['application_status']]);
        }

        return $tracker->fresh(['project']);
    }

    public function updateStatus(NetMeteringTracker $tracker, string $status, ?array $dates = null): NetMeteringTracker
    {
        $updates = ['application_status' => $status];

        if ($dates) {
            $updates = array_merge($updates, $dates);
        }

        return $this->update($tracker, $updates);
    }

    public function dueReminders(int $orgId): Collection
    {
        return NetMeteringTracker::where('organization_id', $orgId)
            ->whereNotNull('next_reminder_date')
            ->where('next_reminder_date', '<=', now()->toDateString())
            ->whereNotIn('application_status', ['final_approved', 'rejected'])
            ->with('project.customer')
            ->orderBy('next_reminder_date')
            ->get();
    }
}
