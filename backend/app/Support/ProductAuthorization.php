<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use Illuminate\Http\Request;

class ProductAuthorization
{
    public static function canManage(?User $user): bool
    {
        return FinancialDataPolicy::canManageProducts($user);
    }

    public static function canViewCost(?User $user): bool
    {
        return FinancialDataPolicy::canViewProductCost($user);
    }

    public static function denyUnlessCanManage(Request $request): void
    {
        abort_unless(self::canManage($request->user()), 403);
    }

    public static function denyUnlessCanViewCost(Request $request): void
    {
        abort_unless(self::canViewCost($request->user()), 403);
    }
}
