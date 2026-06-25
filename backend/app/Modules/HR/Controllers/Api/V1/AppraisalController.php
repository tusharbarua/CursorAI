<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\AppraisalCycleResource;
use App\Http\Resources\HR\EmployeeKpiResource;
use App\Modules\HR\Models\AppraisalCycle;
use App\Modules\HR\Models\EmployeeKpi;
use App\Modules\HR\Requests\StoreAppraisalCycleRequest;
use App\Modules\HR\Requests\StoreEmployeeKpiRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppraisalController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $paginator = AppraisalCycle::query()
            ->where('organization_id', $request->user()->organization_id)
            ->orderByDesc('year')
            ->paginate($request->integer('per_page', 25));

        return $this->paginated(
            $paginator->through(fn ($cycle) => new AppraisalCycleResource($cycle))
        );
    }

    public function store(StoreAppraisalCycleRequest $request): JsonResponse
    {
        $cycle = AppraisalCycle::create(array_merge(
            $request->validated(),
            ['organization_id' => $request->user()->organization_id]
        ));

        return $this->created(new AppraisalCycleResource($cycle));
    }

    public function show(AppraisalCycle $appraisalCycle): JsonResponse
    {
        return $this->success(new AppraisalCycleResource(
            $appraisalCycle->loadCount('kpis')
        ));
    }

    public function update(Request $request, AppraisalCycle $appraisalCycle): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'year' => ['sometimes', 'integer', 'min:2000'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
            'status' => ['sometimes', 'in:draft,active,closed'],
        ]);

        $appraisalCycle->update($validated);

        return $this->success(new AppraisalCycleResource($appraisalCycle->fresh()));
    }

    public function destroy(AppraisalCycle $appraisalCycle): JsonResponse
    {
        $appraisalCycle->delete();

        return $this->success(null, 'Appraisal cycle deleted');
    }

    public function kpis(Request $request, AppraisalCycle $appraisalCycle): JsonResponse
    {
        $query = EmployeeKpi::query()
            ->where('appraisal_cycle_id', $appraisalCycle->id)
            ->with(['employee', 'appraisalCycle']);

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', $employeeId);
        }

        $paginator = $query->paginate($request->integer('per_page', 25));

        return $this->paginated(
            $paginator->through(fn ($kpi) => new EmployeeKpiResource($kpi))
        );
    }

    public function storeKpi(StoreEmployeeKpiRequest $request): JsonResponse
    {
        $kpi = EmployeeKpi::create(array_merge(
            $request->validated(),
            ['organization_id' => $request->user()->organization_id]
        ));

        return $this->created(new EmployeeKpiResource($kpi->load(['employee', 'appraisalCycle'])));
    }
}
