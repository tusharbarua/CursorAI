<?php

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Constants\DocumentCategories;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\ProjectDocumentChecklist;
use App\Modules\Projects\Models\Project;
use Illuminate\Support\Collection;

class DocumentChecklistService
{
    /** @var array<string, string> */
    protected const NET_METERING_ITEMS = [
        'utility_bill' => 'Utility Bill',
        'nid_copy' => 'NID Copy',
        'application_form' => 'Application Form',
        'sld' => 'SLD',
        'agreement' => 'Agreement',
        'test_report' => 'Test Report',
        'completion_certificate' => 'Completion Certificate',
        'inspection_approval' => 'Inspection Approval',
    ];

    public function __construct(
        protected DocumentNotificationService $notifications,
    ) {}

    public function initNetMeteringChecklist(Project $project): Collection
    {
        $items = collect();

        foreach (self::NET_METERING_ITEMS as $code => $label) {
            $item = ProjectDocumentChecklist::firstOrCreate(
                [
                    'project_id' => $project->id,
                    'checklist_type' => 'net_metering',
                    'item_code' => $code,
                ],
                [
                    'organization_id' => $project->organization_id,
                    'item_label' => $label,
                    'is_required' => true,
                    'status' => 'missing',
                ]
            );

            $items->push($item);
        }

        return $items;
    }

    public function listNetMetering(Project $project): Collection
    {
        $existing = ProjectDocumentChecklist::query()
            ->where('project_id', $project->id)
            ->where('checklist_type', 'net_metering')
            ->with('document')
            ->orderBy('item_code')
            ->get();

        if ($existing->isEmpty()) {
            return $this->initNetMeteringChecklist($project);
        }

        return $existing;
    }

    public function updateItem(ProjectDocumentChecklist $item, array $data): ProjectDocumentChecklist
    {
        $item->update($data);

        return $item->fresh(['document']);
    }

    public function missingAlerts(Project $project, string $checklistType = 'net_metering'): Collection
    {
        return ProjectDocumentChecklist::query()
            ->where('project_id', $project->id)
            ->where('checklist_type', $checklistType)
            ->where('is_required', true)
            ->where('status', 'missing')
            ->get();
    }

    public function syncFromDocuments(Project $project, Document $document, string $category): void
    {
        $itemCode = DocumentCategories::checklistItemForCategory($category);

        if (! $itemCode) {
            return;
        }

        $item = ProjectDocumentChecklist::query()
            ->where('project_id', $project->id)
            ->where('checklist_type', 'net_metering')
            ->where('item_code', $itemCode)
            ->first();

        if (! $item) {
            $this->initNetMeteringChecklist($project);
            $item = ProjectDocumentChecklist::query()
                ->where('project_id', $project->id)
                ->where('checklist_type', 'net_metering')
                ->where('item_code', $itemCode)
                ->first();
        }

        if (! $item) {
            return;
        }

        $item->update([
            'document_id' => $document->id,
            'status' => $item->status === 'missing' ? 'uploaded' : $item->status,
        ]);
    }

    public function notifyMissingItems(Project $project): void
    {
        $missing = $this->missingAlerts($project);

        if ($missing->isNotEmpty()) {
            $this->notifications->notifyMissingChecklistItems($project, $missing);
        }
    }
}
