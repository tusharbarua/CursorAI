<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use App\Modules\HR\Models\Employee;

class HrAuthorization
{
    /** @var list<string> */
    public const SENSITIVE_ROLES = ['super-admin', 'director', 'hr'];

    /** @var list<string> */
    public const PAYROLL_ROLES = ['super-admin', 'director', 'hr', 'accounts'];

    public static function canViewSensitive(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::SENSITIVE_ROLES);
    }

    public static function canManagePayroll(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::PAYROLL_ROLES);
    }

    public static function canViewOwnEmployee(?User $user, Employee $employee): bool
    {
        if (! $user) {
            return false;
        }

        return $employee->user_id !== null && (int) $employee->user_id === (int) $user->id;
    }

    public static function isReportingManager(?User $user, Employee $employee): bool
    {
        if (! $user || ! $employee->reporting_manager_id) {
            return false;
        }

        $manager = $employee->relationLoaded('reportingManager')
            ? $employee->reportingManager
            : $employee->reportingManager()->first();

        return $manager && $manager->user_id !== null && (int) $manager->user_id === (int) $user->id;
    }
}
