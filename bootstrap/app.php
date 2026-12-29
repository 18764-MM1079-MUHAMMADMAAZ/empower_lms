<?php

use App\Http\Middleware\SetSecurityHeaders;
use App\Modules\Companies\Http\EnsureCompanyContext;
use App\Modules\Identity\Http\EnsureUserIsActive;
use App\Modules\Roles\Http\EnsurePlatformAdmin;
use App\Modules\Scorm\Http\SeparateContentHost;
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
    )
    ->withEvents(discover: [
        __DIR__.'/../app/Listeners',
        __DIR__.'/../app/Modules/*/Listeners',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SeparateContentHost::class);
        $middleware->web(append: [SetSecurityHeaders::class]);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'company' => EnsureCompanyContext::class,
            'platform' => EnsurePlatformAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
