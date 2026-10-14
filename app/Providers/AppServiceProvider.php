<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use App\Models\Role;
use Illuminate\Support\Facades\Auth;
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

        // Paksa HTTPS jika APP_URL menggunakan https (Ngrok)
        if (str_contains(config('app.url'), 'https')) {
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
        View::composer(['users.index', 'users.modals', 'roles.index'], function ($view) {
            if (Auth::check()) {
                $roles = Role::all();
                $view->with('roles', $roles);
            }
        });
    }
}