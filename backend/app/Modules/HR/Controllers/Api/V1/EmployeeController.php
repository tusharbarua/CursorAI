<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Requests\StoreEmployeeRequest;
use App\Modules\HR\Requests\UpdateEmployeeRequest;
use App\Modules\HR\Services\EmployeeService;
use App\Modules\HR\Services\EmployeeDocumentService;
use App\Modules\HR\Services\HrEmployeeFileService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeController extends ApiController
{
    public function __construct(
        protected EmployeeService $employees,
        protected EmployeeDocumentService $employeeDocuments
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->employees->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'department_id', 'is_active', 'employment_status', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($employee) => new EmployeeResource($employee))
        );
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $employee = $this->employees->create(
            $request->user()->organization_id,
            $request->validated(),
            $request->user()->id,
            $request->file('photo')
        );

        foreach ((array) $request->file('documents', []) as $index => $documentPayload) {
            if (! is_array($documentPayload) || empty($documentPayload['file'])) {
                continue;
            }
            $meta = (array) ($request->input("documents.{$index}") ?? []);
            $this->employeeDocuments->upload(
                $employee,
                [
                    'document_type' => $meta['document_type'] ?? 'other',
                    'notes' => $meta['notes'] ?? null,
                ],
                $documentPayload['file'],
                (int) $request->user()->id
            );
        }

        return $this->created(new EmployeeResource($employee));
    }

    public function show(Employee $employee): JsonResponse
    {
        return $this->success(new EmployeeResource(
            $employee->load(['department', 'designationRelation', 'reportingManager', 'user'])
        ));
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee): JsonResponse
    {
        $employee = $this->employees->update($employee, $request->validated(), $request->file('photo'));

        return $this->success(new EmployeeResource($employee));
    }

    public function destroy(Request $request, Employee $employee): JsonResponse
    {
        if (! $request->user()->can('hr.employees.delete')) {
            abort(403, 'You are not allowed to delete employees.');
        }

        $this->employees->delete($employee, (int) $request->user()->id);

        return $this->success(null, 'Employee deleted');
    }

    public function signedPhoto(Request $request, Employee $employee)
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Invalid or expired photo link.');
        }

        if (! $employee->photo_path || ! Storage::disk(HrEmployeeFileService::STORAGE_DISK)->exists($employee->photo_path)) {
            abort(404, 'Employee photo not found.');
        }

        return Storage::disk(HrEmployeeFileService::STORAGE_DISK)->response(
            $employee->photo_path,
            basename($employee->photo_path),
            ['Content-Type' => $employee->photo_mime_type ?: 'image/webp']
        );
    }
}
