<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            Route::middleware('api')
                ->group(base_path('routes/central.php'));
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(function (Request $request) {
            if (str_starts_with($request->path(), 'admin')) {
                return route('admin.login');
            }

            return null;
        });

        $middleware->alias([
            'tenancy' => \App\Http\Middleware\InitializeTenancyBySubdomainOrHeader::class,
            'role'    => \App\Http\Middleware\CheckRole::class,
            'central' => \App\Http\Middleware\CheckCentralKey::class,
        ]);

        $middleware->prependToPriorityList(
            \App\Http\Middleware\InitializeTenancyBySubdomainOrHeader::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if (str_starts_with($request->path(), 'admin')) {
                return redirect()->route('admin.login');
            }
        });
    })->create();
