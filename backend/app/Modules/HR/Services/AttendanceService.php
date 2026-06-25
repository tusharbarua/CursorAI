<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Attendance;
use App\Modules\HR\Models\AttendanceCorrection;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeShiftAssignment;
use App\Modules\HR\Models\Shift;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Attendance::query()
            ->where('organization_id', $organizationId)
            ->with(['employee', 'shift']);

        if ($employeeId = $filters['employee_id'] ?? null) {
            $query->where('employee_id', $employeeId);
        }

        if ($date = $filters['date'] ?? null) {
            $query->whereDate('attendance_date', $date);
        }

        if ($from = $filters['from'] ?? null) {
            $query->whereDate('attendance_date', '>=', $from);
        }

        if ($to = $filters['to'] ?? null) {
            $query->whereDate('attendance_date', '<=', $to);
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('attendance_date')->paginate($perPage);
    }

    public function manualEntry(int $organizationId, array $data): Attendance
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $data['organization_id'] = $organizationId;

            if (! empty($data['check_in']) && ! empty($data['check_out'])) {
                $data['work_hours'] = $this->calculateWorkHours($data['check_in'], $data['check_out']);
            }

            return Attendance::updateOrCreate(
                [
                    'employee_id' => $data['employee_id'],
                    'attendance_date' => $data['attendance_date'],
                ],
                $data
            );
        });
    }

    public function checkIn(int $organizationId, Employee $employee, array $context = []): Attendance
    {
        $today = now()->toDateString();
        $shift = $this->resolveShift($employee);
        $checkIn = now()->format('H:i:s');
        $status = $this->resolveCheckInStatus($checkIn, $shift);

        return Attendance::updateOrCreate(
            [
                'employee_id' => $employee->id,
                'attendance_date' => $today,
            ],
            [
                'organization_id' => $organizationId,
                'shift_id' => $shift?->id,
                'check_in' => $checkIn,
                'status' => $status,
                'device_id' => $context['device_id'] ?? null,
                'ip_address' => $context['ip_address'] ?? null,
                'location' => $context['location'] ?? null,
            ]
        );
    }

    public function checkOut(Employee $employee, array $context = []): Attendance
    {
        $today = now()->toDateString();
        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $today)
            ->firstOrFail();

        $checkOut = now()->format('H:i:s');
        $attendance->check_out = $checkOut;
        $attendance->work_hours = $this->calculateWorkHours($attendance->check_in, $checkOut);
        $attendance->remarks = $context['remarks'] ?? $attendance->remarks;
        $attendance->save();

        return $attendance->fresh(['employee', 'shift']);
    }

    public function requestCorrection(int $organizationId, array $data, int $requestedBy): AttendanceCorrection
    {
        return AttendanceCorrection::create([
            'organization_id' => $organizationId,
            'attendance_id' => $data['attendance_id'],
            'employee_id' => $data['employee_id'],
            'requested_by' => $requestedBy,
            'corrected_check_in' => $data['corrected_check_in'] ?? null,
            'corrected_check_out' => $data['corrected_check_out'] ?? null,
            'corrected_status' => $data['corrected_status'] ?? null,
            'reason' => $data['reason'],
            'status' => 'pending',
        ]);
    }

    public function approveCorrection(AttendanceCorrection $correction, int $approvedBy): AttendanceCorrection
    {
        return DB::transaction(function () use ($correction, $approvedBy) {
            $attendance = $correction->attendance;
            $attendance->update(array_filter([
                'check_in' => $correction->corrected_check_in,
                'check_out' => $correction->corrected_check_out,
                'status' => $correction->corrected_status,
                'work_hours' => $correction->corrected_check_in && $correction->corrected_check_out
                    ? $this->calculateWorkHours($correction->corrected_check_in, $correction->corrected_check_out)
                    : $attendance->work_hours,
            ], fn ($v) => $v !== null));

            $correction->update([
                'status' => 'approved',
                'approved_by' => $approvedBy,
                'approved_at' => now(),
            ]);

            return $correction->fresh(['attendance', 'employee']);
        });
    }

    public function rejectCorrection(AttendanceCorrection $correction, int $approvedBy): AttendanceCorrection
    {
        $correction->update([
            'status' => 'rejected',
            'approved_by' => $approvedBy,
            'approved_at' => now(),
        ]);

        return $correction->fresh();
    }

    protected function resolveShift(Employee $employee): ?Shift
    {
        $assignment = EmployeeShiftAssignment::query()
            ->where('employee_id', $employee->id)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', now())
            ->where(function ($q) {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now());
            })
            ->with('shift')
            ->first();

        if ($assignment?->shift) {
            return $assignment->shift;
        }

        return Shift::query()
            ->where('organization_id', $employee->organization_id)
            ->where('is_default', true)
            ->where('is_active', true)
            ->first();
    }

    protected function resolveCheckInStatus(string $checkIn, ?Shift $shift): string
    {
        if (! $shift) {
            return 'present';
        }

        $grace = (int) $shift->grace_period_minutes;
        $shiftStart = Carbon::createFromFormat('H:i:s', strlen($shift->start_time) === 5 ? $shift->start_time . ':00' : $shift->start_time);
        $actual = Carbon::createFromFormat('H:i:s', $checkIn);

        return $actual->greaterThan($shiftStart->copy()->addMinutes($grace)) ? 'late' : 'present';
    }

    protected function calculateWorkHours(?string $checkIn, ?string $checkOut): float
    {
        if (! $checkIn || ! $checkOut) {
            return 0;
        }

        $start = Carbon::createFromFormat('H:i:s', strlen($checkIn) === 5 ? $checkIn . ':00' : $checkIn);
        $end = Carbon::createFromFormat('H:i:s', strlen($checkOut) === 5 ? $checkOut . ':00' : $checkOut);

        return round(max(0, $start->diffInMinutes($end) / 60), 2);
    }
}
