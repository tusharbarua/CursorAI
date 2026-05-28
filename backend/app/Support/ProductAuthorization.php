<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use Illuminate\Http\Request;

class ProductAuthorization
{
    public static function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->hasPermissionTo('inventory.products.manage', 'web');
    }

    public static function denyUnlessCanManage(Request $request): void
    {
        abort_unless(self::canManage($request->user()), 403, 'Only administrators can manage products.');
    }
}
