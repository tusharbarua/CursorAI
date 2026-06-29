<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;

class EmployeeDocumentService
{
    public function __construct(
        protected HrEmployeeFileService $files
    ) {}

    public function paginate(Employee $employee, int $perPage = 25, array $excludeTypes = []): LengthAwarePaginator
    {
        return EmployeeDocument::query()
            ->where('employee_id', $employee->id)
            ->when(
                $excludeTypes !== [],
                fn ($q) => $q->whereNotIn('document_type', $excludeTypes)
            )
            ->orderByDesc('document_type')
            ->orderByDesc('version')
            ->paginate($perPage);
    }

    public function upload(Employee $employee, array $data, UploadedFile $file, int $uploadedBy): EmployeeDocument
    {
        $documentType = (string) $data['document_type'];
        $version = (int) EmployeeDocument::query()
            ->where('employee_id', $employee->id)
            ->where('document_type', $documentType)
            ->max('version') + 1;

        $stored = $this->files->storeDocument($employee, $file, $documentType, $version);

        return EmployeeDocument::create([
            'organization_id' => $employee->organization_id,
            'employee_id' => $employee->id,
            'document_type' => $documentType,
            'title' => (string) ($data['title'] ?? $documentType),
            'original_file_name' => $stored['original_file_name'],
            'stored_file_name' => $stored['stored_file_name'],
            'file_path' => $stored['file_path'],
            'mime_type' => $stored['mime_type'],
            'file_size' => $stored['file_size'],
            'version' => $version,
            'notes' => $data['notes'] ?? null,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function archive(EmployeeDocument $document, int $archivedBy): void
    {
        $document->update([
            'archived_by' => $archivedBy,
            'archived_at' => now(),
        ]);
        $document->delete();
    }
}
