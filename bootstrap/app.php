<?php

use App\Http\Middleware\EnsureAccountType;
use App\Http\Middleware\EnsureBusinessIsSetUp;
use App\Http\Middleware\EnsureBusinessMode;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'business' => EnsureBusinessIsSetUp::class,
            'account' => EnsureAccountType::class,
            'mode' => EnsureBusinessMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
