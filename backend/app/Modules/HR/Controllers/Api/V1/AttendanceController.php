<?php

namespace App\Modules\HR\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\HR\AttendanceResource;
use App\Modules\HR\Models\AttendanceCorrection;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Requests\StoreAttendanceRequest;
use App\Modules\HR\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends ApiController
{
    public function __construct(
        protected AttendanceService $attendance
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->attendance->paginate(
            $request->user()->organization_id,
            $request->only(['employee_id', 'date', 'from', 'to', 'status']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($record) => new AttendanceResource($record))
        );
    }

    public function store(StoreAttendanceRequest $request): JsonResponse
    {
        $record = $this->attendance->manualEntry(
            $request->user()->organization_id,
            $request->validated()
        );

        return $this->created(new AttendanceResource($record->load(['employee', 'shift'])));
    }

    public function checkIn(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee($request);

        $record = $this->attendance->checkIn(
            $request->user()->organization_id,
            $employee,
            $request->only(['device_id', 'ip_address', 'location'])
        );

        return $this->success(new AttendanceResource($record->load(['employee', 'shift'])), 'Checked in');
    }

    public function checkOut(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee($request);

        $record = $this->attendance->checkOut(
            $employee,
            $request->only(['remarks'])
        );

        return $this->success(new AttendanceResource($record), 'Checked out');
    }

    public function corrections(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'attendance_id' => ['required', 'exists:attendances,id'],
            'employee_id' => ['required', 'exists:employees,id'],
            'corrected_check_in' => ['nullable', 'date_format:H:i'],
            'corrected_check_out' => ['nullable', 'date_format:H:i'],
            'corrected_status' => ['nullable', 'in:present,absent,late,half_day,leave,holiday'],
            'reason' => ['required', 'string'],
        ]);

        $correction = $this->attendance->requestCorrection(
            $request->user()->organization_id,
            $validated,
            $request->user()->id
        );

        return $this->created($correction);
    }

    public function approveCorrection(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $correction = $this->attendance->approveCorrection($correction, $request->user()->id);

        return $this->success($correction, 'Correction approved');
    }

    public function rejectCorrection(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $correction = $this->attendance->rejectCorrection($correction, $request->user()->id);

        return $this->success($correction, 'Correction rejected');
    }

    protected function resolveEmployee(Request $request): Employee
    {
        if ($employeeId = $request->input('employee_id')) {
            return Employee::query()->findOrFail($employeeId);
        }

        return Employee::query()
            ->where('organization_id', $request->user()->organization_id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }
}
