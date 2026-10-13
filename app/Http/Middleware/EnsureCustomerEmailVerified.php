<?php

namespace App\Http\Middleware;

use App\Support\Registration\PendingVerification;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sabuk pengaman OTP: pelanggan yang MASIH memegang sesi login tetapi emailnya belum
 * terverifikasi (akun lama yang sedang login saat fitur diaktifkan) dikeluarkan dari
 * guard `customer`. Pola sama dengan AuthenticateCustomerSession (middleware web global).
 *
 * Yang SENGAJA tidak dilakukan: tidak mengalihkan permintaan non-GET/JSON dan tidak
 * menyentuh checkout. Di permintaan seperti itu pengguna cukup menjadi tamu untuk
 * request ini, yaitu perilaku guest storefront yang sudah ada. Hanya halaman dashboard
 * (GET html) yang diarahkan ke halaman kode.
 *
 * Tidak aktif selama `registration.otp_enabled` = false.
 */
class EnsureCustomerEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('registration.otp_enabled')) {
            return $next($request);
        }

        $guard = Auth::guard('customer');

        if (! $request->hasSession() || ! $guard->check()) {
            return $next($request);
        }

        $customer = $guard->user();

        if ($customer->hasVerifiedEmail()) {
            return $next($request);
        }

        $guard->logout();

        if ($request->isMethod('GET') && ! $request->expectsJson() && $request->is('dashboard', 'dashboard/*')) {
            PendingVerification::set($request, $customer);

            return redirect()->route('storefront.verify-email')
                ->with('otp_notice', 'Verifikasi emailmu untuk melanjutkan.');
        }

        return $next($request);
    }
}
