<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\ShiftResource;
use App\Modules\HR\Models\Shift;
use App\Modules\HR\Requests\StoreShiftRequest;
use App\Modules\HR\Requests\UpdateShiftRequest;
use App\Modules\HR\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends ApiController
{
    public function __construct(
        protected ShiftService $shifts
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->shifts->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'is_active']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($shift) => new ShiftResource($shift))
        );
    }

    public function store(StoreShiftRequest $request): JsonResponse
    {
        $shift = $this->shifts->create(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new ShiftResource($shift));
    }

    public function show(Shift $shift): JsonResponse
    {
        return $this->success(new ShiftResource($shift));
    }

    public function update(UpdateShiftRequest $request, Shift $shift): JsonResponse
    {
        $shift = $this->shifts->update($shift, $request->validated());

        return $this->success(new ShiftResource($shift));
    }

    public function destroy(Shift $shift): JsonResponse
    {
        $this->shifts->delete($shift);

        return $this->success(null, 'Shift deleted');
    }
}
