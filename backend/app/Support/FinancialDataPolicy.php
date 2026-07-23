<?php

namespace App\Support;

use App\Modules\Core\Models\User;

class FinancialDataPolicy
{
    /** @var list<string> */
    public const PRODUCT_COST_ROLES = ['super-admin', 'director', 'accounts'];

    /** @var list<string> */
    public const PRODUCT_MANAGE_ROLES = ['super-admin', 'director', 'accounts'];

    /** @var list<string> */
    public const FINANCIAL_NOTIFICATION_ROLES = ['super-admin', 'director', 'accounts'];

    /** @var list<string> */
    public const ADHOC_INVOICE_ROLES = ['super-admin', 'accounts'];

    /** @var list<string> */
    public const INVOICE_OVERRIDE_ROLES = ['super-admin', 'accounts'];

    public static function canCreateAdhocInvoice(?User $user): bool
    {
        return self::userHasAnyRole($user, self::ADHOC_INVOICE_ROLES);
    }

    public static function canOverrideInvoiceControls(?User $user): bool
    {
        return self::userHasAnyRole($user, self::INVOICE_OVERRIDE_ROLES);
    }

    public static function canViewProductCost(?User $user): bool
    {
        return self::userHasAnyRole($user, self::PRODUCT_COST_ROLES);
    }

    public static function canManageProducts(?User $user): bool
    {
        return self::userHasAnyRole($user, self::PRODUCT_MANAGE_ROLES);
    }

    /**
     * @param  list<string>  $roles
     */
    public static function userHasAnyRole(?User $user, array $roles): bool
    {
        if (! $user) {
            return false;
        }

        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }
}
