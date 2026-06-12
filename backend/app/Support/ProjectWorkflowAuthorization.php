<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectStage;
use App\Modules\Projects\Models\ProjectTeamMember;

class ProjectWorkflowAuthorization
{
    /** @var list<string> */
    public const APPROVAL_ROLES = ['super-admin', 'director'];

    /** @var list<string> */
    public const BOM_COSTING_ROLES = ['super-admin', 'director'];

    /** @var list<string> */
    public const BOM_DRAFT_ROLES = ['super-admin', 'director', 'sales'];

    public static function canApproveStage(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::APPROVAL_ROLES);
    }

    public static function canViewBomCosting(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::BOM_COSTING_ROLES);
    }

    public static function canManageBomCosting(?User $user): bool
    {
        return self::canViewBomCosting($user);
    }

    public static function canApproveBom(?User $user): bool
    {
        return self::canApproveStage($user);
    }

    public static function canCompleteProject(?User $user): bool
    {
        return self::canApproveStage($user);
    }

    public static function canManageBomDraft(?User $user, Project $project): bool
    {
        if (! $user) {
            return false;
        }

        if (FinancialDataPolicy::userHasAnyRole($user, self::BOM_DRAFT_ROLES)) {
            return true;
        }

        return ProjectTeamMember::query()
            ->where('project_id', $project->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public static function isProjectTeamMember(?User $user, Project $project): bool
    {
        if (! $user) {
            return false;
        }

        if ((int) $project->project_manager_id === (int) $user->id) {
            return true;
        }

        return ProjectTeamMember::query()
            ->where('project_id', $project->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public static function canUpdateStage(?User $user, Project $project, ?ProjectStage $stage = null): bool
    {
        if (! $user) {
            return false;
        }

        if (self::canApproveStage($user)) {
            return true;
        }

        if (! self::isProjectTeamMember($user, $project)) {
            return false;
        }

        if (! $stage) {
            return true;
        }

        return $stage->assignments()
            ->where('user_id', $user->id)
            ->exists();
    }
}
