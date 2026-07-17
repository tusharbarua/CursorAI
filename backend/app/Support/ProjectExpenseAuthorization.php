<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;

class ProjectExpenseAuthorization
{
    /** Roles that create field expenses / expense projects. */
    public const FIELD_ROLES = ['super-admin', 'director', 'sales', 'engineer'];

    /** Roles that approve / verify expenses. */
    public const APPROVER_ROLES = ['super-admin', 'director', 'accounts'];

    /** Supervisory roles that see every expense project in the organization. */
    public const VIEW_ALL_ROLES = ['super-admin', 'director', 'accounts', 'hr'];

    /** Anyone who may open Expense Tracking at all. */
    public const VIEW_ROLES = ['super-admin', 'director', 'accounts', 'hr', 'sales', 'engineer'];

    public static function canView(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::VIEW_ROLES)
            || FinancialDataPolicy::userHasAnyRole($user, ['viewer']);
    }

    public static function canViewAll(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::VIEW_ALL_ROLES);
    }

    public static function canCreate(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::FIELD_ROLES);
    }

    public static function canManageAll(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, ['super-admin', 'director']);
    }

    public static function canApprove(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::APPROVER_ROLES);
    }

    public static function canDeleteVerified(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, ['super-admin', 'director']);
    }

    /**
     * Whether the user may open this project's expense workspace.
     * Supervisors see all; field users see projects they created, manage, or are assigned to.
     */
    public static function canAccessProject(?User $user, Project $project): bool
    {
        if (! $user || ! self::canView($user)) {
            return false;
        }

        if (self::canViewAll($user)) {
            return true;
        }

        $userId = (int) $user->id;

        if ((int) ($project->created_by ?? 0) === $userId) {
            return true;
        }

        if ((int) ($project->project_manager_id ?? 0) === $userId) {
            return true;
        }

        if ((int) ($project->site_supervisor_id ?? 0) === $userId) {
            return true;
        }

        if ((int) ($project->sales_person_id ?? 0) === $userId) {
            return true;
        }

        return $project->teamMembers()
            ->where('user_id', $userId)
            ->exists();
    }

    /**
     * Apply list scoping for Expense Tracking hubs.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Modules\Projects\Models\Project>  $query
     * @return \Illuminate\Database\Eloquent\Builder<\App\Modules\Projects\Models\Project>
     */
    public static function scopeExpenseProjects($query, User $user, ?string $access = null)
    {
        $access = $access ?: (self::canViewAll($user) ? 'all' : 'own');

        if ($access === 'all') {
            if (! self::canViewAll($user)) {
                // Fall back to own rather than leaking.
                $access = 'own';
            } else {
                return $query;
            }
        }

        $userId = (int) $user->id;

        return $query->where(function ($q) use ($userId) {
            $q->where('created_by', $userId)
                ->orWhere('project_manager_id', $userId)
                ->orWhere('site_supervisor_id', $userId)
                ->orWhere('sales_person_id', $userId)
                ->orWhereHas('teamMembers', fn ($tm) => $tm->where('user_id', $userId));
        });
    }
}
