<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Attendance;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeLifecycleEvent;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\PayrollPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class HrDashboardService
{
    public function stats(int $organizationId): array
    {
        $today = Carbon::today()->toDateString();

        $totalEmployees = Employee::query()
            ->where('organization_id', $organizationId)
            ->count();

        $activeEmployees = Employee::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where('employment_status', 'active')
            ->count();

        $onLeaveToday = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->count();

        $presentToday = Attendance::query()
            ->where('organization_id', $organizationId)
            ->whereDate('attendance_date', $today)
            ->whereIn('status', ['present', 'late', 'half_day'])
            ->count();

        $lateToday = Attendance::query()
            ->where('organization_id', $organizationId)
            ->whereDate('attendance_date', $today)
            ->where('status', 'late')
            ->count();

        $absentToday = max(0, $activeEmployees - $presentToday - $onLeaveToday);

        $pendingLeaveRequests = LeaveRequest::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->count();

        $currentMonth = (int) now()->month;
        $currentYear = (int) now()->year;

        $currentMonthPayrollCost = (float) PayrollPeriod::query()
            ->where('organization_id', $organizationId)
            ->where('month', $currentMonth)
            ->where('year', $currentYear)
            ->value('total_net') ?? 0;

        $upcomingContractExpiry = Employee::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->whereNotNull('contract_end_date')
            ->whereBetween('contract_end_date', [$today, Carbon::today()->addDays(30)->toDateString()])
            ->count();

        $recentJoinings = Employee::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('join_date')
            ->orderByDesc('join_date')
            ->limit(5)
            ->get()
            ->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->full_name,
                'join_date' => $e->join_date?->format('Y-m-d'),
            ])
            ->all();

        $recentActivities = EmployeeLifecycleEvent::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('event_date')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (EmployeeLifecycleEvent $event) => [
                'description' => trim($event->event_type . ': ' . ($event->description ?? '')),
                'created_at' => $event->created_at?->toIso8601String(),
            ])
            ->all();

        return [
            'total_employees' => $totalEmployees,
            'active_employees' => $activeEmployees,
            'on_leave_today' => $onLeaveToday,
            'present_today' => $presentToday,
            'late_today' => $lateToday,
            'absent_today' => $absentToday,
            'pending_leave_requests' => $pendingLeaveRequests,
            'current_month_payroll_cost' => $currentMonthPayrollCost,
            'upcoming_contract_expiry' => $upcomingContractExpiry,
            'recent_joinings' => $recentJoinings,
            'recent_activities' => $recentActivities,
        ];
    }
}
