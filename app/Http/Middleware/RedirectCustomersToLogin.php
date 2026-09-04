<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sama seperti middleware 'auth:customer' bawaan, tapi mengarahkan tamu ke
 * halaman login STOREFRONT, bukan ke route('login') bawaan Laravel.
 *
 * route('login') sudah dipakai panel admin (fisiknya /admin/login) — kalau
 * dashboard pelanggan memakai middleware 'auth:customer' polos, pelanggan
 * yang belum masuk akan diarahkan ke halaman login admin, bukan /masuk.
 *
 * Didaftarkan sebagai alias 'auth.customer' di bootstrap/app.php. Dipakai
 * lewat Route::middleware('auth.customer') seperti middleware biasa —
 * BUKAN closure inline, yang ditolak RouteRegistrar karena middleware harus
 * berupa string/class, bukan Closure.
 */
class RedirectCustomersToLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::guard('customer')->check()) {
            return redirect()->guest(route('storefront.login'));
        }

        return $next($request);
    }
}
