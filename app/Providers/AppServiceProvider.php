<?php

namespace App\Providers;

use App\Mail\Transport\BrevoApiTransport;
use App\Mail\Transport\ResendApiTransport;
use App\Mail\Transport\ResendBrevoFailoverTransport;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use App\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL; // Tambahkan ini

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Produksi tidak boleh berjalan dengan APP_DEBUG=true: halaman error
        // debug membocorkan stack trace, path, dan potongan konfigurasi.
        // Dipaksa mati (bukan sekadar dilaporkan) supaya salah konfigurasi
        // .env di server tidak berujung kebocoran. Local/testing tak tersentuh.
        if ($this->app->environment('production') && config('app.debug')) {
            config(['app.debug' => false]);
            \Illuminate\Support\Facades\Log::warning('APP_DEBUG=true terdeteksi di production dan dimatikan otomatis. Perbaiki .env server.');
        }

        // Terapkan daftar trusted proxies dari config ter-cache (config/trustedproxies.php)
        // supaya `php artisan config:cache` di production tidak mematikan TRUSTED_PROXIES.
        $trustedProxies = config('trustedproxies.resolved', config('trustedproxies.private', ['127.0.0.0/8', '::1/128']));
        if (is_array($trustedProxies) && $trustedProxies !== []) {
            \Illuminate\Http\Middleware\TrustProxies::at($trustedProxies);
        }

        // Paksa HTTPS jika APP_URL menggunakan https://
        if (str_starts_with(strtolower((string) config('app.url')), 'https://')) {
            URL::forceScheme('https');
        }

        // Kunci host semua URL yang dibangun (link reset password, invoice,
        // dst.) ke APP_URL. Tanpa ini host diambil dari header Host /
        // X-Forwarded-Host milik request, yang bisa dipalsukan penyerang
        // untuk membuat email resmi memuat link ke domain lain. Dilewati di
        // lokal/testing supaya `php artisan serve` dan test tetap jalan.
        if (!$this->app->environment(['local', 'testing']) && filled(config('app.url'))) {
            URL::forceRootUrl(config('app.url'));
        }

        // Sitemap ikut status admin tanpa edit XML manual (lihat SitemapSourceObserver).
        foreach ([\App\Models\Article::class, \App\Models\ServiceCategory::class, \App\Models\VipService::class] as $model) {
            $model::observe(\App\Observers\SitemapSourceObserver::class);
        }

        \App\Models\User::observe(\App\Observers\ActivityObserver::class);

        // Daftarkan custom Resend HTTP API (primary), Brevo HTTP API (fallback),
        // dan orchestrator failover Resend -> Brevo (MAIL_MAILER=failover).
        $makeResendTransport = static function (array $config = []): ResendApiTransport {
            $resend = (array) config('services.resend', []);

            return new ResendApiTransport(
                apiKey: (string) ($config['key'] ?? $config['api_key'] ?? $resend['key'] ?? ''),
                endpoint: (string) ($config['endpoint'] ?? $resend['endpoint'] ?? ResendApiTransport::DEFAULT_ENDPOINT),
                timeout: max(1, (int) ($config['timeout'] ?? $resend['timeout'] ?? config('mail.mailers.smtp.timeout', 10))),
                defaultFromEmail: (string) ($resend['from_email'] ?? config('mail.from.address', '')),
                defaultFromName: (string) ($resend['from_name'] ?? config('mail.from.name', '')),
                enforceRateLimit: (bool) ($config['enforce_rate_limit'] ?? true),
            );
        };

        $makeBrevoTransport = static function (array $config = []): BrevoApiTransport {
            $brevo = (array) config('services.brevo', []);

            return new BrevoApiTransport(
                apiKey: (string) ($config['api_key'] ?? $brevo['api_key'] ?? ''),
                endpoint: (string) ($config['endpoint'] ?? $brevo['endpoint'] ?? BrevoApiTransport::DEFAULT_ENDPOINT),
                timeout: max(1, (int) ($config['timeout'] ?? $brevo['timeout'] ?? config('mail.mailers.smtp.timeout', 10))),
                enforceRateLimit: (bool) ($config['enforce_rate_limit'] ?? true),
                defaultFromEmail: (string) ($brevo['sender_email'] ?? config('mail.from.address', '')),
                defaultFromName: (string) ($brevo['sender_name'] ?? config('mail.from.name', '')),
            );
        };

        Mail::extend('resend', $makeResendTransport);
        Mail::extend('brevo', $makeBrevoTransport);
        Mail::extend('resend_failover', function (array $config = []) use ($makeResendTransport, $makeBrevoTransport) {
            return new ResendBrevoFailoverTransport(
                primary: $makeResendTransport(['enforce_rate_limit' => false]),
                fallback: $makeBrevoTransport(['enforce_rate_limit' => false]),
                dedupTtlSeconds: max(30, (int) ($config['dedup_ttl_seconds'] ?? config('mail.mailers.failover.dedup_ttl_seconds', 300))),
            );
        });

        // Catat denyut daemon queue worker (favor-queue.service) setiap >= 60 detik
        // saat worker looping, agar ops:watchdog memantau worker tanpa jadwal queue:work ganda.
        $lastQueueHeartbeat = 0;
        Queue::looping(function () use (&$lastQueueHeartbeat): void {
            $now = time();
            if ($now - $lastQueueHeartbeat < 60 && ! $this->app->runningUnitTests()) {
                return;
            }

            $lastQueueHeartbeat = $now;
            \App\Support\Heartbeat::beat(\App\Support\Heartbeat::QUEUE_WORKER);
        });

        // Voucher dilepas bila pesanan mati sebelum dibayar (batal/kedaluwarsa/gagal/dihapus).
        \App\Models\VipTransaction::observe(\App\Observers\VoucherReleaseObserver::class);
        View::composer(['users.index', 'users.modals', 'roles.index'], function ($view) {
            if (Auth::check()) {
                $roles = Role::all();
                $view->with('roles', $roles);
            }
        });
    }
}