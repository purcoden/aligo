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

        \App\Models\User::observe(\App\Observers\ActivityObserver::class);
        View::composer('*', function ($view) {
            if (Auth::check()) {
                $roles = Role::all();
                $view->with('roles', $roles);
            }
        });
    }
}