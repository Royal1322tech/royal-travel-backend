<?php

use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\EnsureB2BApiPermission;
use App\Http\Middleware\EnsureCompanyPermission;
use App\Http\Middleware\EnsureCurrentB2BSession;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))

    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api_v1.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',

        then: function (): void {

            // Admin Routes
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));

            // B2B Routes
            Route::middleware('web')
                ->group(base_path('routes/b2b.php'));
        },
    )

    // B2B Website & Application Real-Time Broadcasting
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        [
            'prefix' => 'api/v1',
            'middleware' => [
                'api',
                'auth:sanctum',
            ],
        ]
    )

    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->trustProxies(
            at: array_filter(
                explode(',', env('TRUSTED_PROXIES', '172.16.1.0/24'))
            )
        );

        // Separate session cookie for the Company Portal
        $middleware->web(prepend: [
            \App\Http\Middleware\UseCompanyPortalSessionCookie::class,
        ]);

        $middleware->web(append: [
            EnsureCurrentB2BSession::class,
            SetLocale::class,
        ]);

        $middleware->api(append: [
            SetLocale::class,
        ]);

        $middleware->alias([
            'company.permission' => EnsureCompanyPermission::class,

            'admin.permission' => EnsureAdminPermission::class,

            'b2b.api.permission' => EnsureB2BApiPermission::class,
        ]);

        $middleware->redirectUsersTo(function ($request) {

            if ($request->is('admin/*')) {
                return route('admin.dashboard');
            }

            return '/';
        });

        $middleware->redirectGuestsTo(function ($request) {

            if ($request->is('admin/*')) {
                return route('admin.login');
            }

            if ($request->is('b2b/*')) {
                return route('b2b.login');
            }

            return route('login');
        });

    })

    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            // Do not log bound applicant details on a handled website uniqueness race.
            if (app()->bound('request') && request()->is('api/v1/transportation/*')) return false;
        });
        $exceptions->render(function (\Illuminate\Database\UniqueConstraintViolationException $exception, Request $request) {
            if ($request->is('api/v1/transportation/*')) {
                return response()->json(['message' => 'A conflicting registration already exists. Review the entered details.'], 409)
                    ->header('Cache-Control', 'private, no-store');
            }
        });

        $exceptions->render(function (\App\Exceptions\BookingContactConfigurationUnavailable $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'code' => \App\Exceptions\BookingContactConfigurationUnavailable::ERROR_CODE,
                ], $exception->getStatusCode());
            }
        });


        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is(
                'api/v1/b2b/auth/forgot-password',
                'api/v1/b2b/auth/reset-password',
                'api/v1/broadcasting/auth',
                'api/v1/transportation/*',
            ) || $request->expectsJson()
        );

    })

    ->create();