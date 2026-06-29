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
    public const HR_MANAGER_ROLES = ['super-admin', 'director', 'hr'];
    public const DOCUMENT_SENSITIVE_TYPES = [
        'nid',
        'passport',
        'contract',
        'appointment_letter',
        'salary_revision_letter',
        'warning_letter',
        'clearance_document',
    ];

    public static function canViewSensitive(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::SENSITIVE_ROLES);
    }

    public static function canManagePayroll(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::PAYROLL_ROLES);
    }

    public static function canManageEmployees(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::HR_MANAGER_ROLES);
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

    public static function canAccessEmployeeDocument(?User $user, Employee $employee, string $documentType): bool
    {
        if (! $user) {
            return false;
        }

        if (self::canManageEmployees($user)) {
            return true;
        }

        if (! self::canViewOwnEmployee($user, $employee)) {
            return false;
        }

        return ! in_array($documentType, self::DOCUMENT_SENSITIVE_TYPES, true);
    }
}
