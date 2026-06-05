<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class QuotationCostingAuthorization
{
    /** @var list<string> */
    public const ROLES = ['super-admin', 'director'];

    public static function canView(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::ROLES);
    }

    public static function canManage(?User $user): bool
    {
        return self::canView($user);
    }
}
