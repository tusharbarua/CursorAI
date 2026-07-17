<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class QuotationVerificationAuthorization
{
    public const REVOKE_ROLES = ['super-admin'];

    public static function canRevoke(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        foreach (self::REVOKE_ROLES as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }
}
