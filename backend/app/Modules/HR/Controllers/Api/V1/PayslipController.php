<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\PayslipResource;
use App\Modules\HR\Models\Payslip;
use App\Modules\HR\Services\PayslipPdfService;
use App\Support\HrAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayslipController extends ApiController
{
    public function __construct(
        protected PayslipPdfService $pdf
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Payslip::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['employee', 'payrollPeriod']);

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', $employeeId);
        }

        if (! HrAuthorization::canManagePayroll($request->user())) {
            $employeeIds = \App\Modules\HR\Models\Employee::query()
                ->where('user_id', $request->user()->id)
                ->pluck('id');
            $query->whereIn('employee_id', $employeeIds);
        }

        $paginator = $query->orderByDesc('year')->orderByDesc('month')->paginate($request->integer('per_page', 25));

        return $this->paginated(
            $paginator->through(fn ($payslip) => new PayslipResource($payslip))
        );
    }

    public function show(Request $request, Payslip $payslip): JsonResponse
    {
        $this->authorizePayslip($request, $payslip);

        return $this->success(new PayslipResource(
            $payslip->load(['employee', 'payrollPeriod', 'payrollItem'])
        ));
    }

    public function pdf(Request $request, Payslip $payslip)
    {
        $this->authorizePayslip($request, $payslip);

        return $this->pdf->download($payslip);
    }

    protected function authorizePayslip(Request $request, Payslip $payslip): void
    {
        if (HrAuthorization::canManagePayroll($request->user())) {
            return;
        }

        $employee = $payslip->employee ?? $payslip->employee()->first();

        if ($employee && HrAuthorization::canViewOwnEmployee($request->user(), $employee)) {
            return;
        }

        abort(403, 'You are not allowed to view this payslip.');
    }
}
