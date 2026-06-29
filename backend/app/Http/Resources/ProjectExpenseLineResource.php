<?php

namespace App\Http\Resources;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class ProjectExpenseLineResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line_no' => $this->line_no,
            'person_name' => $this->person_name,
            'description' => $this->description,
            'amount' => (float) $this->amount,
        ];
    }
}
