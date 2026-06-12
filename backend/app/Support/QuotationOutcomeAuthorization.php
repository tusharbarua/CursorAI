<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class QuotationOutcomeAuthorization
{
    /** @var list<string> */
    public const OUTCOME_ROLES = ['super-admin', 'director', 'sales'];

    /** @var list<string> */
    public const ARCHIVE_ROLES = ['super-admin'];

    public static function canSetOutcome(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::OUTCOME_ROLES);
    }

    public static function canArchive(?User $user): bool
    {
        return FinancialDataPolicy::userHasAnyRole($user, self::ARCHIVE_ROLES);
    }
}
