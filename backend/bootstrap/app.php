<?php

use App\Exceptions\Handler;
use App\Http\Middleware\EnsureOrganizationContext;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnforceFinancialRoutes;
use App\Http\Middleware\EnforceRoutePermission;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES', '*'),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX,
        );

        $trustedHosts = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_HOSTS', ''))
        )));

        if ($trustedHosts !== []) {
            $middleware->trustHosts(at: $trustedHosts, subdomains: false);
        }

        $middleware->alias([
            'org' => EnsureOrganizationContext::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'financial' => \App\Http\Middleware\RequireFinancialAccess::class,
            'rbac' => EnforceRoutePermission::class,
            'financial.routes' => EnforceFinancialRoutes::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return app(Handler::class)->renderApi($request, $e);
            }
        });
    })
    ->create();
