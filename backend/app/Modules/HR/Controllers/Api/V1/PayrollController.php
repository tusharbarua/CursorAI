<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\PayrollItemResource;
use App\Http\Resources\HR\PayrollPeriodResource;
use App\Modules\HR\Models\PayrollPeriod;
use App\Modules\HR\Models\PayrollRun;
use App\Modules\HR\Requests\StorePayrollPeriodRequest;
use App\Modules\HR\Services\PayrollService;
use App\Support\HrAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollController extends ApiController
{
    public function __construct(
        protected PayrollService $payroll
    ) {}

    public function periods(Request $request): JsonResponse
    {
        $this->authorizePayroll($request);

        $paginator = $this->payroll->paginatePeriods(
            $request->user()->organization_id,
            $request->only(['year', 'status']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($period) => new PayrollPeriodResource($period))
        );
    }

    public function storePeriod(StorePayrollPeriodRequest $request): JsonResponse
    {
        $this->authorizePayroll($request);

        $period = $this->payroll->createPeriod(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new PayrollPeriodResource($period));
    }

    public function run(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        $this->authorizePayroll($request);

        $run = $this->payroll->runPayroll($payrollPeriod, $request->user()->id);

        return $this->success([
            'run' => $run,
            'items' => PayrollItemResource::collection($run->items),
        ], 'Payroll run completed');
    }

    public function approve(Request $request, PayrollPeriod $payrollPeriod): JsonResponse
    {
        $this->authorizePayroll($request);

        $period = $this->payroll->approvePeriod($payrollPeriod, $request->user()->id);

        return $this->success(new PayrollPeriodResource($period), 'Payroll period approved');
    }

    public function items(PayrollRun $payrollRun): JsonResponse
    {
        $items = $this->payroll->listItems($payrollRun);

        return $this->success(PayrollItemResource::collection($items));
    }

    protected function authorizePayroll(Request $request): void
    {
        if (! HrAuthorization::canManagePayroll($request->user())) {
            abort(403, 'You are not allowed to manage payroll.');
        }
    }
}
