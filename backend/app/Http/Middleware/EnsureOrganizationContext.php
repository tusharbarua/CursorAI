<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $headerOrgId = $request->header('X-Organization-Id');

        if ($headerOrgId && $user && (int) $headerOrgId !== (int) $user->organization_id) {
            if (! $user->hasRole('super-admin')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Organization context mismatch.',
                ], 403);
            }
        }

        if ($user && ! $user->organization_id && ! $user->hasRole('super-admin')) {
            return response()->json([
                'success' => false,
                'message' => 'User is not assigned to an organization.',
            ], 403);
        }

        $organizationId = $headerOrgId ?? $user?->organization_id;

        if ($user && ! $organizationId) {
            return response()->json([
                'success' => false,
                'message' => 'Organization context is required.',
            ], 403);
        }

        if ($organizationId) {
            app()->instance('current_organization_id', (int) $organizationId);
        }

        return $next($request);
    }
}
