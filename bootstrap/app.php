<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // PERCAYAI PROXY NGROK
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'checkAccess' => \App\Http\Middleware\CheckAccess::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'accurate/callback',
            'api/accurate/webhook',
            'webhooks/vipayment'
        ]);

        $middleware->statefulApi();

        // MASUKKAN KE GRUP WEB SEPERTI INI
        $middleware->web(append: [
            \App\Http\Middleware\ForceRememberMe::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
