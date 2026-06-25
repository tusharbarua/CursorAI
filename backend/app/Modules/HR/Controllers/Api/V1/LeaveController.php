<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\LeaveBalanceResource;
use App\Http\Resources\HR\LeaveRequestResource;
use App\Http\Resources\HR\LeaveTypeResource;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Requests\StoreLeaveRequestRequest;
use App\Modules\HR\Services\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaveController extends ApiController
{
    public function __construct(
        protected LeaveService $leave
    ) {}

    public function types(Request $request): JsonResponse
    {
        $types = $this->leave->listTypes($request->user()->organization_id);

        return $this->success(LeaveTypeResource::collection($types));
    }

    public function balances(Request $request): JsonResponse
    {
        $paginator = $this->leave->paginateBalances(
            $request->user()->organization_id,
            $request->only(['employee_id', 'year']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($balance) => new LeaveBalanceResource($balance))
        );
    }

    public function requests(Request $request): JsonResponse
    {
        $paginator = $this->leave->paginateRequests(
            $request->user()->organization_id,
            $request->only(['employee_id', 'status']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($leaveRequest) => new LeaveRequestResource($leaveRequest))
        );
    }

    public function storeRequest(StoreLeaveRequestRequest $request): JsonResponse
    {
        $leaveRequest = $this->leave->submitRequest(
            $request->user()->organization_id,
            $request->validated(),
            $request->user()->id
        );

        return $this->created(new LeaveRequestResource($leaveRequest));
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $leaveRequest = $this->leave->approve($leaveRequest, $request->user()->id);

        return $this->success(new LeaveRequestResource($leaveRequest), 'Leave approved');
    }

    public function reject(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string'],
        ]);

        $leaveRequest = $this->leave->reject($leaveRequest, $request->user()->id, $validated['reason']);

        return $this->success(new LeaveRequestResource($leaveRequest), 'Leave rejected');
    }
}
