<?php

namespace App\Modules\Documents\Services;

use App\Modules\Core\Models\User;
use App\Modules\Documents\Models\ProjectDocumentChecklist;
use App\Modules\Projects\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentNotificationService
{
    public function notifyMissingChecklistItems(Project $project, Collection $missingItems): void
    {
        $recipientIds = collect([
            $project->project_manager_id,
            $project->site_supervisor_id,
        ])->filter()->unique();

        if ($recipientIds->isEmpty()) {
            return;
        }

        $labels = $missingItems->pluck('item_label')->implode(', ');

        foreach ($recipientIds as $userId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $project->organization_id,
                'type' => 'document_checklist_missing',
                'notifiable_type' => User::class,
                'notifiable_id' => $userId,
                'data' => json_encode([
                    'project_id' => $project->id,
                    'project_code' => $project->project_code,
                    'project_name' => $project->name,
                    'missing_items' => $missingItems->map(fn (ProjectDocumentChecklist $item) => [
                        'item_code' => $item->item_code,
                        'item_label' => $item->item_label,
                    ])->values()->all(),
                    'message' => "Missing net metering documents: {$labels}",
                ]),
                'title' => 'Missing Net Metering Documents',
                'module' => 'documents',
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function notifyBundleReady(Project $project, int $userId, string $bundleType, string $downloadToken): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $project->organization_id,
            'type' => 'document_bundle_ready',
            'notifiable_type' => User::class,
            'notifiable_id' => $userId,
            'data' => json_encode([
                'project_id' => $project->id,
                'bundle_type' => $bundleType,
                'download_token' => $downloadToken,
                'message' => 'Document bundle is ready for download.',
            ]),
            'title' => 'Document Bundle Ready',
            'module' => 'documents',
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
