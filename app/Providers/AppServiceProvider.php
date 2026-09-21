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

        \App\Models\User::observe(\App\Observers\ActivityObserver::class);
        View::composer('*', function ($view) {
            if (Auth::check()) {
                $roles = Role::all();
                $view->with('roles', $roles);
            }
        });
    }
}