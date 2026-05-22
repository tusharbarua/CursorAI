<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireFinancialAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        if ($user->hasRole('super-admin') || $user->has_financial_access) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Financial access is required for this resource.',
        ], 403);
    }
}
