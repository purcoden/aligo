<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menutup sesi pelanggan lain begitu kata sandi akun berubah (ganti sandi atau
 * reset lewat email). AuthenticateSession bawaan Laravel terikat ke guard
 * default ('web' = panel admin) sehingga tidak berlaku untuk guard 'customer';
 * versi ini melakukan hal yang sama untuk guard 'customer'.
 *
 * Sidik jari sandi disimpan di sesi pada request pertama, lalu dibandingkan
 * di tiap request berikutnya. Sesi yang sidik jarinya tidak cocok (dibuat
 * sebelum sandi diganti) di-logout. Sesi perangkat yang sedang mengganti
 * sandi diperbarui otomatis di akhir request.
 */
class AuthenticateCustomerSession
{
    private const KEY = 'password_hash_customer';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('customer');

        if (!$request->hasSession()) {
            return $next($request);
        }

        // Request login: belum terautentikasi saat masuk, tetapi sidik jari sandi
        // wajib dicatat setelah controller selesai agar sesi baru ini ikut
        // terputus bila sandi kemudian diganti/di-reset.
        if (!$guard->check()) {
            $response = $next($request);

            if ($guard->check()) {
                $request->session()->put(self::KEY, $this->fingerprint($guard->user()->getAuthPassword()));
            }

            return $response;
        }

        // Akun dinonaktifkan admin: sesi web yang sudah terbuka ikut diputus.
        if (!$guard->user()->is_active) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('storefront.login');
        }

        $current = $this->fingerprint($guard->user()->getAuthPassword());
        $stored  = $request->session()->get(self::KEY);

        if ($stored !== null && !hash_equals($stored, $current)) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('storefront.login');
        }

        $response = $next($request);

        // Ambil ulang: sandi bisa saja berubah di dalam request ini.
        if ($guard->check()) {
            $request->session()->put(self::KEY, $this->fingerprint($guard->user()->getAuthPassword()));
        }

        return $response;
    }

    private function fingerprint(string $passwordHash): string
    {
        return hash_hmac('sha256', $passwordHash, (string) config('app.key'));
    }
}
