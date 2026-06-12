<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class PurchaseOrderAuthorization
{
    /** @var list<string> */
    public const DELETE_ROLES = ['super-admin'];

    public static function canDelete(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::DELETE_ROLES);
    }

    public static function assertCanDelete(?User $user): void
    {
        abort_unless(self::canDelete($user), 403, 'Forbidden');
    }
}
