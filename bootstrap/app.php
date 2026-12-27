<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            require __DIR__ . '/../routes/cs_gateway.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Proxy yang dipercaya dibaca dari config/trustedproxies.php (resolved)
        // di AppServiceProvider::boot() agar tetap bekerja saat `php artisan
        // config:cache` aktif di production (env() di sini akan bernilai null
        // bila config di-cache). Host URL email juga dikunci ke APP_URL.

        $middleware->alias([
            'checkAccess'     => \App\Http\Middleware\CheckAccess::class,
            // Dipakai rute /dashboard/* di routes/web.php. Middleware kecil
            // yang mengarahkan tamu ke /masuk (storefront.login), bukan ke
            // route('login') bawaan yang sudah dipakai panel admin.
            'auth.customer'   => \App\Http\Middleware\RedirectCustomersToLogin::class,
            'cs.gateway.auth' => \App\Http\Middleware\AuthenticateCsGateway::class,
        ]);

        // Endpoint yang dipanggil server lain, bukan browser. Semuanya
        // diverifikasi lewat signature masing-masing, bukan token CSRF.
        // Tripay WAJIB ada di sini: tanpa itu callback pembayarannya ditolak
        // 419 sebelum controller sempat jalan, dan transaksi yang sudah
        // dibayar akan tetap berstatus "Menunggu Pembayaran".
        $middleware->validateCsrfTokens(except: [
            'webhooks/vipayment',
            'webhooks/digiflazz',
            'webhooks/duitku',
        ]);

        $middleware->prepend(\App\Http\Middleware\BlockAdminOnPublicTunnel::class);

        $middleware->statefulApi();

        // MASUKKAN KE GRUP WEB SEPERTI INI
        $middleware->web(append: [
            // Global (bukan hanya rute dashboard) supaya sidik jari sandi tersimpan
            // sejak request pertama setelah login, termasuk sesi yang belum pernah
            // membuka dashboard.
            \App\Http\Middleware\AuthenticateCustomerSession::class,
            \App\Http\Middleware\EnsureCustomerEmailVerified::class,
            \App\Http\Middleware\EnforceFullMaintenanceMode::class,
            \App\Http\Middleware\CaptureReferralCookie::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Respons JSON (polling, checkout, API) tidak boleh memuat teks bawaan
        // framework: berbahasa Inggris dan pada 404 model memuat nama class
        // ("No query results for model [App\Models\...]"). Kalimatnya sama
        // dengan halaman error HTML di resources/views/errors. Validasi (422)
        // dan respons yang sudah dibentuk sendiri tidak disentuh; saat debug
        // detail asli tetap tampil untuk developer.
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if (!$request->expectsJson() || config('app.debug')) {
                return null;
            }

            if ($e instanceof \Illuminate\Validation\ValidationException
                || $e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                return null;
            }

            $outage  = 'Layanan sedang mengalami gangguan. Silakan coba lagi beberapa saat lagi.';
            $headers = [];

            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                [$status, $message] = [404, 'Data tidak ditemukan.'];
            } elseif ($e instanceof \Illuminate\Session\TokenMismatchException) {
                [$status, $message] = [419, 'Sesi Anda telah berakhir. Muat ulang halaman lalu coba lagi.'];
            } elseif ($e instanceof \Illuminate\Auth\AuthenticationException) {
                [$status, $message] = [401, 'Silakan masuk terlebih dahulu.'];
            } elseif ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                [$status, $message] = [403, 'Anda tidak memiliki akses.'];
            } elseif ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                $status  = $e->getStatusCode();
                $headers = $e->getHeaders();
                $message = match (true) {
                    $status === 429 => 'Terlalu banyak permintaan. Coba lagi sebentar lagi.',
                    $status === 403 => 'Anda tidak memiliki akses.',
                    $status >= 500  => $outage,
                    default         => 'Permintaan tidak dapat diproses.',
                };
            } else {
                [$status, $message] = [500, $outage];
            }

            return response()->json(['message' => $message], $status, $headers);
        });
    })->create();

// Di local development (ketika .env.local ada dan .env tidak ada), muat .env.local.
// Di production (/var/www/aligo), .env tetap dipakai otomatis tanpa perubahan.
if (is_file(dirname(__DIR__) . '/.env.local') && ! is_file(dirname(__DIR__) . '/.env')) {
    $app->loadEnvironmentFrom('.env.local');
}

return $app;
