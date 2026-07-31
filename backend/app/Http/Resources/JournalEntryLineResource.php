<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JournalEntryLineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_number' => $this->line_number,
            'account_id' => $this->account_id,
            'debit' => (float) $this->debit,
            'credit' => (float) $this->credit,
            'description' => $this->description,
            'cost_center' => $this->cost_center,
            'project_code' => $this->project_code,
            'customer_id' => $this->customer_id,
            'supplier_id' => $this->supplier_id,
            'project_id' => $this->project_id,
            'account' => new ChartOfAccountResource($this->whenLoaded('account')),
        ];
    }
}
