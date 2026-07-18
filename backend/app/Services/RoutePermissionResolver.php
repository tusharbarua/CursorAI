<?php

namespace App\Services;

class RoutePermissionResolver
{
    public function resolve(?string $routeName): ?string
    {
        if (! $routeName) {
            return null;
        }

        $overrides = config('route_permissions.overrides', []);

        if (isset($overrides[$routeName])) {
            return $overrides[$routeName];
        }

        $parts = explode('.', $routeName);

        if (count($parts) < 2) {
            return null;
        }

        $routeAction = array_pop($parts);
        $actionMap = config('route_permissions.action_map', []);
        $permissionAction = $actionMap[$routeAction] ?? null;

        if (! $permissionAction) {
            return null;
        }

        $module = $parts[0];
        // Top-level module resources (e.g. projects.index) use module name as the permission resource.
        $resourceSegment = count($parts) > 1 ? $parts[1] : $module;
        $aliases = config('route_permissions.resource_aliases', []);
        $resource = $aliases[$resourceSegment] ?? $resourceSegment;

        if ($module === 'inventory' && $resourceSegment === 'reports') {
            $resource = $aliases[$routeAction] ?? 'stock-levels';
        }

        if ($module === 'accounting' && $resourceSegment === 'reports') {
            $resource = 'reports';
        }

        if ($module === 'core' && $resourceSegment === 'company') {
            $resource = 'settings';
        }

        if ($module === 'reporting') {
            // Keep explicit reporting resources (e.g. daily-conveyance); only default overview to dashboard.
            if ($resourceSegment === 'dashboard' || $resource === 'reporting' || $resourceSegment === 'overview') {
                $resource = 'dashboard';
            }
        }

        if ($module === 'documents' && $resourceSegment === 'search') {
            return 'documents.documents.view';
        }

        if ($module === 'solar') {
            $resource = 'calculators';
        }

        if ($module === 'procurement' && $resourceSegment === 'suppliers') {
            $module = 'sales';
            $resource = 'suppliers';
        }

        if ($module === 'sales' && in_array($resourceSegment, ['quotation-templates', 'quotation-terms'], true)) {
            $resource = 'quotations';
        }

        return "{$module}.{$resource}.{$permissionAction}";
    }

    /** @return list<string> */
    public function financialPatterns(): array
    {
        return config('route_permissions.financial_patterns', []);
    }

    public function requiresFinancialAccess(?string $routeName): bool
    {
        if (! $routeName) {
            return false;
        }

        foreach ($this->financialPatterns() as $pattern) {
            if (fnmatch($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }

    public function isExempt(?string $routeName): bool
    {
        if (! $routeName) {
            return true;
        }

        return in_array($routeName, config('route_permissions.exempt', []), true);
    }
}
