<?php

namespace App\Http\Middleware;

use App\Services\RoutePermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceFinancialRoutes
{
    public function __construct(
        protected RoutePermissionResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if (! $this->resolver->requiresFinancialAccess($routeName)) {
            return $next($request);
        }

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
