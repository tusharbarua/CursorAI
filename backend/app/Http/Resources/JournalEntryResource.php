<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JournalEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entry_number' => $this->entry_number,
            'entry_date' => $this->entry_date?->format('Y-m-d'),
            'entry_type' => $this->entry_type,
            'status' => $this->status,
            'narration' => $this->narration,
            'total_debit' => (float) $this->total_debit,
            'total_credit' => (float) $this->total_credit,
            'currency' => $this->currency,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'financial_year_id' => $this->financial_year_id,
            'fiscal_period_id' => $this->fiscal_period_id,
            'posted_at' => $this->posted_at?->toIso8601String(),
            'lines' => JournalEntryLineResource::collection($this->whenLoaded('lines')),
            'creator' => new UserResource($this->whenLoaded('creator')),
            'poster' => new UserResource($this->whenLoaded('poster')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
