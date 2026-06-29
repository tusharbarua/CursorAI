<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class EmployeeDocumentResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'document_type' => $this->document_type,
            'title' => $this->title,
            'original_file_name' => $this->original_file_name,
            'stored_file_name' => $this->stored_file_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'version' => $this->version,
            'notes' => $this->notes,
            'uploaded_by' => $this->uploaded_by,
            'uploaded_at' => $this->created_at?->toIso8601String(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
