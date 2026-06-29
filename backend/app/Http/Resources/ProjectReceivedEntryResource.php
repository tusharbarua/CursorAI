<?php

namespace App\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class ProjectReceivedEntryResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'entry_date' => $this->entry_date?->format('Y-m-d'),
            'amount' => (float) $this->amount,
            'medium' => $this->medium,
            'reference_no' => $this->reference_no,
            'remarks' => $this->remarks,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
