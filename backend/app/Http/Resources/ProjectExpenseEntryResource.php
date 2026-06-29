<?php

namespace App\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class ProjectExpenseEntryResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'entry_date' => $this->entry_date?->format('Y-m-d'),
            'expense_type' => $this->expense_type,
            'total_amount' => (float) $this->total_amount,
            'remarks' => $this->remarks,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'lines' => ProjectExpenseLineResource::collection($this->whenLoaded('lines')),
            'attachments' => ProjectExpenseAttachmentResource::collection($this->whenLoaded('attachments')),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
            ]),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
