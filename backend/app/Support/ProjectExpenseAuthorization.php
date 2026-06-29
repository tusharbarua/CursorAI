<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class ProjectExpenseAuthorization
{
  public const FIELD_ROLES = ['super-admin', 'director', 'sales', 'engineer'];
  public const APPROVER_ROLES = ['super-admin', 'director', 'accounts'];
  public const VIEW_ROLES = ['super-admin', 'director', 'accounts', 'sales', 'engineer'];

  public static function canView(?User $user): bool
  {
    return FinancialDataPolicy::userHasAnyRole($user, self::VIEW_ROLES)
      || FinancialDataPolicy::userHasAnyRole($user, ['viewer']);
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
}
