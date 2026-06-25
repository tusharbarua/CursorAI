<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Requests\StoreEmployeeRequest;
use App\Modules\HR\Requests\UpdateEmployeeRequest;
use App\Modules\HR\Services\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeController extends ApiController
{
    public function __construct(
        protected EmployeeService $employees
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
            $request->user()->id
        );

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
        $employee = $this->employees->update($employee, $request->validated());

        return $this->success(new EmployeeResource($employee));
    }

    public function destroy(Request $request, Employee $employee): JsonResponse
    {
        if (! $request->user()->can('hr.employees.delete')) {
            abort(403, 'You are not allowed to delete employees.');
        }

        $this->employees->delete($employee);

        return $this->success(null, 'Employee deleted');
    }
}
