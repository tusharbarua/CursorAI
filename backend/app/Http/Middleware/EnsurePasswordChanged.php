<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks API access until must_change_password users update their password.
 * Auth routes (me/logout/password/refresh) remain outside the rbac group.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (bool) $user->must_change_password) {
            return response()->json([
                'success' => false,
                'message' => 'Password change required before continuing.',
                'code' => 'MUST_CHANGE_PASSWORD',
                'errors' => (object) [
                    'password' => ['You must change your password before accessing the application.'],
                ],
            ], 403);
        }

        return $next($request);
    }
}
