<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\EmployeeDocumentResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDocument;
use App\Modules\HR\Requests\UploadEmployeeDocumentRequest;
use App\Modules\HR\Services\EmployeeDocumentService;
use App\Modules\HR\Services\HrEmployeeFileService;
use App\Support\HrAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends ApiController
{
    public function __construct(
        protected EmployeeDocumentService $documents
    ) {}

    public function index(Request $request, Employee $employee): JsonResponse
    {
        $user = $request->user();
        $canManage = HrAuthorization::canManageEmployees($user);
        $canViewOwn = HrAuthorization::canViewOwnEmployee($user, $employee);

        if (! $canManage && ! $canViewOwn) {
            return $this->error('You are not allowed to view employee documents.', 403);
        }

        $items = $this->documents
            ->paginate(
                $employee,
                $request->integer('per_page', 25),
                $canManage ? [] : HrAuthorization::DOCUMENT_SENSITIVE_TYPES
            )
            ->through(fn (EmployeeDocument $document) => new EmployeeDocumentResource($document));

        return $this->paginated($items);
    }

    public function store(UploadEmployeeDocumentRequest $request, Employee $employee): JsonResponse
    {
        if (! HrAuthorization::canManageEmployees($request->user())) {
            return $this->error('You are not allowed to upload employee documents.', 403);
        }

        $document = $this->documents->upload(
            $employee,
            $request->validated(),
            $request->file('file'),
            (int) $request->user()->id
        );

        return $this->created(new EmployeeDocumentResource($document));
    }

    public function download(Request $request, Employee $employee, EmployeeDocument $document): StreamedResponse|JsonResponse
    {
        if ((int) $document->employee_id !== (int) $employee->id) {
            return $this->error('Document does not belong to this employee.', 404);
        }

        if (! HrAuthorization::canAccessEmployeeDocument($request->user(), $employee, (string) $document->document_type)) {
            return $this->error('You are not allowed to download this document.', 403);
        }

        if (! Storage::disk(HrEmployeeFileService::STORAGE_DISK)->exists($document->file_path)) {
            return $this->error('File not found.', 404);
        }

        return Storage::disk(HrEmployeeFileService::STORAGE_DISK)->download(
            $document->file_path,
            $document->original_file_name ?? $document->stored_file_name ?? 'employee-document'
        );
    }

    public function destroy(Request $request, Employee $employee, EmployeeDocument $document): JsonResponse
    {
        if ((int) $document->employee_id !== (int) $employee->id) {
            return $this->error('Document does not belong to this employee.', 404);
        }

        if (! HrAuthorization::canManageEmployees($request->user())) {
            return $this->error('You are not allowed to archive this document.', 403);
        }

        $this->documents->archive($document, (int) $request->user()->id);

        return $this->success(null, 'Employee document archived');
    }
}
