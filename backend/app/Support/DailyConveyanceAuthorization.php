<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use Carbon\Carbon;

class DailyConveyanceAuthorization
{
    public const EARLIEST_YEAR = 2026;

    public const EARLIEST_MONTH = 1;

    public const VIEW_ALL_ROLES = ['super-admin', 'director', 'accounts', 'hr'];

    public const APPROVER_ROLES = ['super-admin', 'director', 'accounts', 'hr'];

    public const FIELD_ROLES = ['sales', 'engineer', 'hr', 'accounts', 'super-admin', 'director'];

    public static function earliestDate(): Carbon
    {
        return Carbon::create(self::EARLIEST_YEAR, self::EARLIEST_MONTH, 1)->startOfDay();
    }

    public static function isPeriodAllowed(int $year, int $month): bool
    {
        if ($month < 1 || $month > 12) {
            return false;
        }

        return ($year > self::EARLIEST_YEAR)
            || ($year === self::EARLIEST_YEAR && $month >= self::EARLIEST_MONTH);
    }

    public static function canAccessFeature(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('reporting.daily-conveyance.view')
            || $user->can('reporting.reports.view')
            || FinancialDataPolicy::userHasAnyRole($user, self::FIELD_ROLES);
    }

    public static function canViewAll(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole('super-admin') || $user->hasRole('director')) {
            return true;
        }

        return $user->can('reporting.daily-conveyance.view')
            && FinancialDataPolicy::userHasAnyRole($user, self::VIEW_ALL_ROLES);
    }

    public static function canCreate(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('reporting.daily-conveyance.create')
            || FinancialDataPolicy::userHasAnyRole($user, self::FIELD_ROLES);
    }

    public static function canSubmit(?User $user): bool
    {
        return self::canCreate($user);
    }

    public static function canApprove(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('reporting.daily-conveyance.approve')
            || FinancialDataPolicy::userHasAnyRole($user, self::APPROVER_ROLES);
    }

    public static function canReject(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('reporting.daily-conveyance.reject')
            || FinancialDataPolicy::userHasAnyRole($user, self::APPROVER_ROLES);
    }

    public static function canManageAll(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole('super-admin')
            || $user->hasRole('director')
            || ($user->can('reporting.daily-conveyance.update')
                && FinancialDataPolicy::userHasAnyRole($user, ['accounts', 'hr', 'director', 'super-admin']));
    }

    public static function canUnlock(?User $user): bool
    {
        return $user && ($user->hasRole('super-admin') || $user->hasRole('director'));
    }

    public static function canAccessUserReport(?User $actor, int $targetUserId): bool
    {
        if (! $actor || ! self::canAccessFeature($actor)) {
            return false;
        }

        if ((int) $actor->id === $targetUserId) {
            return true;
        }

        return self::canViewAll($actor);
    }

    public static function canEditReport(?User $actor, DailyConveyanceMonthlyReport $report): bool
    {
        if (! $actor) {
            return false;
        }

        // Locked reports stay read-only until an authorized unlock.
        if (self::canManageAll($actor)) {
            return $report->status !== DailyConveyanceMonthlyReport::STATUS_LOCKED;
        }

        if ((int) $actor->id !== (int) $report->user_id) {
            return false;
        }

        return $report->isEditableByOwner() && self::canCreate($actor);
    }

    public static function canDeleteEntry(?User $actor, DailyConveyanceMonthlyReport $report): bool
    {
        return self::canEditReport($actor, $report);
    }
}
