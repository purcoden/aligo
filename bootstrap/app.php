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
        // Proxy yang dipercaya. Default '*' = hanya IP pemanggil langsung (perilaku
        // lama). Di produksi isi TRUSTED_PROXIES dengan IP/CIDR reverse proxy
        // (mis. Cloudflare/nginx) supaya header X-Forwarded-* dari klien lain
        // tidak dipercaya. Host URL yang dibangun untuk email sudah dikunci ke
        // APP_URL di AppServiceProvider, jadi Host/X-Forwarded-Host palsu tidak
        // bisa lagi meracuni link reset password.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES')
            ? array_map('trim', explode(',', (string) env('TRUSTED_PROXIES')))
            : '*');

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
            'webhooks/vipayment',
            'webhooks/midtrans',
        ]);

        $middleware->statefulApi();

        // MASUKKAN KE GRUP WEB SEPERTI INI
        $middleware->web(append: [
            \App\Http\Middleware\ForceRememberMe::class,
            // Global (bukan hanya rute dashboard) supaya sidik jari sandi tersimpan
            // sejak request pertama setelah login, termasuk sesi yang belum pernah
            // membuka dashboard.
            \App\Http\Middleware\AuthenticateCustomerSession::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
