<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\DesignationResource;
use App\Modules\HR\Models\Designation;
use App\Modules\HR\Requests\StoreDesignationRequest;
use App\Modules\HR\Requests\UpdateDesignationRequest;
use App\Modules\HR\Services\DesignationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DesignationController extends ApiController
{
    public function __construct(
        protected DesignationService $designations
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->designations->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'department_id', 'is_active']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($designation) => new DesignationResource($designation))
        );
    }

    public function store(StoreDesignationRequest $request): JsonResponse
    {
        $designation = $this->designations->create(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new DesignationResource($designation->load('department')));
    }

    public function show(Designation $designation): JsonResponse
    {
        return $this->success(new DesignationResource($designation->load('department')));
    }

    public function update(UpdateDesignationRequest $request, Designation $designation): JsonResponse
    {
        $designation = $this->designations->update($designation, $request->validated());

        return $this->success(new DesignationResource($designation));
    }

    public function destroy(Designation $designation): JsonResponse
    {
        $this->designations->delete($designation);

        return $this->success(null, 'Designation deleted');
    }
}
