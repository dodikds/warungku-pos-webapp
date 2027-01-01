<?php

use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSubscribed;
use App\Http\Middleware\EnsureTenantUser;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => EnsureTenantUser::class,
            'subscribed' => EnsureSubscribed::class,
            'role' => EnsureRole::class,
            'verified.api' => EnsureEmailVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
    })->create();
