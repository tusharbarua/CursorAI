<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\EmployeeResource;
use App\Http\Resources\UserResource;
use App\Modules\HR\Exceptions\EmployeeOnboardingException;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Requests\StoreEmployeeRequest;
use App\Modules\HR\Requests\UpdateEmployeeRequest;
use App\Modules\HR\Services\EmployeeDocumentService;
use App\Modules\HR\Services\EmployeeOnboardingService;
use App\Modules\HR\Services\EmployeeService;
use App\Modules\HR\Services\HrEmployeeFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EmployeeController extends ApiController
{
    public function __construct(
        protected EmployeeService $employees,
        protected EmployeeDocumentService $employeeDocuments,
        protected EmployeeOnboardingService $onboarding,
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
        $documentUploads = [];
        foreach ((array) $request->file('documents', []) as $index => $documentPayload) {
            if (! is_array($documentPayload) || empty($documentPayload['file'])) {
                continue;
            }
            $meta = (array) ($request->input("documents.{$index}") ?? []);
            $documentUploads[] = [
                'file' => $documentPayload['file'],
                'document_type' => $meta['document_type'] ?? 'other',
                'notes' => $meta['notes'] ?? null,
            ];
        }

        $idempotencyKey = $request->header('Idempotency-Key')
            ?: $request->input('idempotency_key');

        try {
            $employee = $this->onboarding->onboard(
                (int) $request->user()->organization_id,
                $request->validated(),
                $request->user(),
                $request->file('photo'),
                $documentUploads,
                is_string($idempotencyKey) && $idempotencyKey !== '' ? $idempotencyKey : null,
            );
        } catch (EmployeeOnboardingException $e) {
            return $e->render();
        }

        return $this->created(new EmployeeResource($employee));
    }

    public function linkableUsers(Request $request): JsonResponse
    {
        $users = $this->onboarding->linkableUsers(
            (int) $request->user()->organization_id,
            $request->string('search')->toString() ?: null
        );

        return $this->success(UserResource::collection(collect($users)->each->loadMissing('roles')));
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

        $mime = app(HrEmployeeFileService::class)->resolvePhotoMime(
            $employee->photo_mime_type,
            $employee->photo_path
        );

        return Storage::disk(HrEmployeeFileService::STORAGE_DISK)->response(
            $employee->photo_path,
            basename($employee->photo_path),
            [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }
}
