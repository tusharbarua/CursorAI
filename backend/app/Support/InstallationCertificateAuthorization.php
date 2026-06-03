<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class InstallationCertificateAuthorization
{
    /** @var list<string> */
    public const CREATE_ROLES = ['super-admin', 'director', 'sales', 'engineer'];

    /** @var list<string> */
    public const UPDATE_ROLES = ['super-admin', 'director'];

    /** @var list<string> */
    public const DELETE_ROLES = ['super-admin'];

    public static function canCreate(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::CREATE_ROLES);
    }

    public static function canUpdate(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::UPDATE_ROLES);
    }

    public static function canDelete(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::DELETE_ROLES);
    }
}
