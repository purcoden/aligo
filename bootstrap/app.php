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
            'checkAccess'   => \App\Http\Middleware\CheckAccess::class,
            // Dipakai rute /dashboard/* di routes/web.php. Middleware kecil
            // yang mengarahkan tamu ke /masuk (storefront.login), bukan ke
            // route('login') bawaan yang sudah dipakai panel admin.
            'auth.customer' => \App\Http\Middleware\RedirectCustomersToLogin::class,
        ]);

        // Endpoint yang dipanggil server lain, bukan browser. Semuanya
        // diverifikasi lewat signature masing-masing, bukan token CSRF.
        // Midtrans WAJIB ada di sini: tanpa itu notifikasi pembayarannya
        // ditolak 419 sebelum controller sempat jalan, dan transaksi yang
        // sudah dibayar akan tetap berstatus "Menunggu Pembayaran".
        $middleware->validateCsrfTokens(except: [
            'accurate/callback',
            'api/accurate/webhook',
            'webhooks/vipayment',
            'webhooks/midtrans',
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
