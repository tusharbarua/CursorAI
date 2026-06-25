<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\DepartmentResource;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Requests\StoreDepartmentRequest;
use App\Modules\HR\Requests\UpdateDepartmentRequest;
use App\Modules\HR\Services\DepartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends ApiController
{
    public function __construct(
        protected DepartmentService $departments
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->departments->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'is_active', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($department) => new DepartmentResource($department))
        );
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = $this->departments->create(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new DepartmentResource($department));
    }

    public function show(Department $department): JsonResponse
    {
        return $this->success(new DepartmentResource(
            $department->load(['parent', 'head'])->loadCount('employees')
        ));
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        $department = $this->departments->update($department, $request->validated());

        return $this->success(new DepartmentResource($department));
    }

    public function destroy(Department $department): JsonResponse
    {
        $this->departments->delete($department);

        return $this->success(null, 'Department deleted');
    }
}
