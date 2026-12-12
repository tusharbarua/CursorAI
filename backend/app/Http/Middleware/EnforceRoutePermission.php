<?php

namespace App\Http\Middleware;

use App\Services\AuditService;
use App\Services\RoutePermissionResolver;
use App\Support\DailyConveyanceAuthorization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceRoutePermission
{
    public function __construct(
        protected RoutePermissionResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        if ($user->hasRole('super-admin')) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if ($this->resolver->isExempt($routeName)) {
            return $next($request);
        }

        $permission = $this->resolver->resolve($routeName);

        if (! $permission) {
            AuditService::logPermissionDenied($request, 'unmapped:'.$routeName);

            return response()->json([
                'success' => false,
                'message' => 'Route permission mapping missing.',
                'errors' => ['permission' => ['Route not authorized: '.$routeName]],
            ], 403);
        }

        if (! $user->can($permission) && ! DailyConveyanceAuthorization::grantsSelfServicePermission($user, $permission)) {
            AuditService::logPermissionDenied($request, $permission);

            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to perform this action.',
                'errors' => ['permission' => [$permission]],
            ], 403);
        }

        return $next($request);
    }
}
