<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProjectDocumentChecklistResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'checklist_type' => $this->checklist_type,
            'item_code' => $this->item_code,
            'item_label' => $this->item_label,
            'is_required' => $this->is_required,
            'status' => $this->status,
            'document_id' => $this->document_id,
            'document' => new DocumentResource($this->whenLoaded('document')),
            'expiry_date' => $this->expiry_date?->format('Y-m-d'),
            'submitted_at' => $this->submitted_at?->format('Y-m-d'),
            'approved_at' => $this->approved_at?->format('Y-m-d'),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
