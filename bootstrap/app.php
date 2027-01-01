<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureTokenScope;
use App\Http\Middleware\LimitApiRequests;
use App\Support\ApiError;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnsureAccountIsActive::class]);
        $middleware->api(prepend: [LimitApiRequests::class]);
        // Before the event in the address is looked up, so a token with another scope cannot find out which events exist.
        $middleware->appendToPriorityList(after: AuthenticatesRequests::class, append: EnsureTokenScope::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash('captcha');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(
            fn (Throwable $e, Request $request) => $request->is('api/*') ? ApiError::render($e) : null,
        );
    })->create();
