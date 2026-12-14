<?php

use App\Http\Middleware\AllowOfflineCopy;
use App\Http\Middleware\EnsureAccountType;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureBusinessIsSetUp;
use App\Http\Middleware\EnsureBusinessMode;
use App\Http\Middleware\LogoutBlockedUsers;
use App\Support\ErrorAlert;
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
            'admin' => EnsureAdmin::class,
            'offline' => AllowOfflineCopy::class,
        ]);
        $middleware->web(append: [LogoutBlockedUsers::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Erros graves em produção: a equipa fica a saber logo (sininho e email).
        $exceptions->report(fn (Throwable $e) => ErrorAlert::notify($e));
    })->create();
