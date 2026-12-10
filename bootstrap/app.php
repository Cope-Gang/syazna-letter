<?php

use App\Http\Middleware\EnsureLetterAccess;
use App\Http\Middleware\EnsureSystemMaintenanceAccess;
use App\Http\Middleware\SetLetterLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLetterLocale::class]);
        $middleware->alias([
            'letter.access' => EnsureLetterAccess::class,
            'letter.maintenance' => EnsureSystemMaintenanceAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
