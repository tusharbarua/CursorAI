<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Services\NotificationService;
use App\Modules\HR\Models\LeaveBalance;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LeaveService
{
    public function __construct(
        protected NotificationService $notifications
    ) {}

    public function listTypes(int $organizationId): \Illuminate\Support\Collection
    {
        return LeaveType::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function paginateBalances(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = LeaveBalance::query()
            ->where('organization_id', $organizationId)
            ->with(['employee', 'leaveType']);

        if ($employeeId = $filters['employee_id'] ?? null) {
            $query->where('employee_id', $employeeId);
        }

        if ($year = $filters['year'] ?? null) {
            $query->where('year', $year);
        }

        return $query->orderByDesc('year')->paginate($perPage);
    }

    public function ensureBalance(int $organizationId, int $employeeId, int $leaveTypeId, int $year): LeaveBalance
    {
        $leaveType = LeaveType::query()->findOrFail($leaveTypeId);

        return LeaveBalance::firstOrCreate(
            [
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'year' => $year,
            ],
            [
                'organization_id' => $organizationId,
                'allocated' => $leaveType->annual_allocation,
                'used' => 0,
                'carried_forward' => 0,
                'balance' => $leaveType->annual_allocation,
            ]
        );
    }

    public function paginateRequests(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->with(['employee', 'leaveType', 'approvedBy']);

        if ($employeeId = $filters['employee_id'] ?? null) {
            $query->where('employee_id', $employeeId);
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    public function submitRequest(int $organizationId, array $data, ?int $submittedBy = null): LeaveRequest
    {
        $totalDays = $this->calculateDays($data['start_date'], $data['end_date']);

        $request = LeaveRequest::create([
            'organization_id' => $organizationId,
            'employee_id' => $data['employee_id'],
            'leave_type_id' => $data['leave_type_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'days' => $totalDays,
            'total_days' => $totalDays,
            'reason' => $data['reason'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'status' => 'pending',
        ]);

        $this->notifications->notifyLeaveSubmitted($organizationId, [
            'leave_request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'total_days' => (float) $totalDays,
        ], $submittedBy);

        return $request->load(['employee', 'leaveType']);
    }

    public function approve(LeaveRequest $request, int $approvedBy): LeaveRequest
    {
        if ($request->status !== 'pending') {
            throw new InvalidArgumentException('Only pending leave requests can be approved.');
        }

        return DB::transaction(function () use ($request, $approvedBy) {
            $days = (float) ($request->total_days ?? $request->days);
            $year = (int) Carbon::parse($request->start_date)->year;

            $leaveType = $request->leaveType ?? LeaveType::query()->find($request->leave_type_id);

            if ($leaveType && $leaveType->is_paid) {
                $balance = $this->ensureBalance(
                    $request->organization_id,
                    $request->employee_id,
                    $request->leave_type_id,
                    $year
                );

                if ((float) $balance->balance < $days) {
                    throw new InvalidArgumentException('Insufficient leave balance.');
                }

                $balance->used = (float) $balance->used + $days;
                $balance->balance = (float) $balance->balance - $days;
                $balance->save();
            }

            $request->update([
                'status' => 'approved',
                'approved_by' => $approvedBy,
                'approved_at' => now(),
            ]);

            $this->notifications->notifyLeaveApproved($request->organization_id, [
                'leave_request_id' => $request->id,
                'employee_id' => $request->employee_id,
            ]);

            return $request->fresh(['employee', 'leaveType', 'approvedBy']);
        });
    }

    public function reject(LeaveRequest $request, int $rejectedBy, string $reason): LeaveRequest
    {
        if ($request->status !== 'pending') {
            throw new InvalidArgumentException('Only pending leave requests can be rejected.');
        }

        $request->update([
            'status' => 'rejected',
            'approved_by' => $rejectedBy,
            'approved_at' => now(),
            'rejection_reason' => $reason,
        ]);

        $this->notifications->notifyLeaveRejected($request->organization_id, [
            'leave_request_id' => $request->id,
            'employee_id' => $request->employee_id,
            'reason' => $reason,
        ]);

        return $request->fresh(['employee', 'leaveType', 'approvedBy']);
    }

    protected function calculateDays(string $startDate, string $endDate): float
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        return (float) ($start->diffInDays($end) + 1);
    }
}
