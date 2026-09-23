<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use App\Support\CustomerValidation;

/**
 * Auth SESSION untuk halaman storefront (/masuk, /daftar) — beda dari
 * App\Http\Controllers\Api\AuthController yang menerbitkan token Sanctum
 * untuk konsumen non-browser. Guard 'customer' didefinisikan terpisah dari
 * guard 'web' milik panel admin di config/auth.php: satu kebocoran sesi
 * tidak menembus dua sisi.
 *
 * Validasi input sengaja disamakan persis dengan Api\AuthController supaya
 * dua jalur pendaftaran (web dan API) tidak menghasilkan aturan berbeda
 * untuk akun yang sama.
 */
class AuthController extends Controller
{
    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32));
    }

    public function showLogin()
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.home');
        }

        return view('store.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login'    => 'required|string|max:190',
            'password' => 'required|string',
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        $key = 'storefront-login:' . sha1(mb_strtolower($data['login']) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }

        $customer = Customer::query()
            ->where('username', $data['login'])
            ->orWhere('email', $data['login'])
            ->orWhere('phone', Customer::normalizePhone($data['login']) ?? '-')
            ->first();

        // Hash::check dijalankan juga untuk akun yang tidak ada supaya waktu
        // respons tidak membedakan "akun tidak ada" dari "sandi salah".
        $hash = $customer?->password ?? self::dummyHash();

        if (!\Illuminate\Support\Facades\Hash::check($data['password'], $hash) || !$customer) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages(['login' => 'Akun atau kata sandi salah.']);
        }

        if (!$customer->is_active) {
            throw ValidationException::withMessages(['login' => 'Akun Anda dinonaktifkan. Hubungi admin.']);
        }

        RateLimiter::clear($key);

        $customer->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        Auth::guard('customer')->login($customer, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('storefront.home'));
    }

    public function showRegister()
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.home');
        }

        return view('store.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'     => 'required|string|max:120',
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/', 'unique:customers,username'],
            'email'    => 'required|email|max:190|unique:customers,email',
            'phone'    => 'required|string|max:24',
            'password' => 'required|string|min:8|confirmed',
        ], CustomerValidation::messages([
            'username.regex'     => 'Username hanya boleh berisi huruf, angka, titik, dan garis bawah.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]), CustomerValidation::attributes());

        $phone = Customer::normalizePhone($data['phone']);

        if ($phone === null || strlen($phone) < 10) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp tidak valid.']);
        }

        if (Customer::withTrashed()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp sudah terdaftar.']);
        }

        $customer = Customer::create([
            'name'     => $data['name'],
            'username' => $data['username'],
            'email'    => $data['email'],
            'phone'    => $phone,
            'password' => $data['password'],
        ]);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->route('storefront.home')->with('status', 'Pendaftaran berhasil. Selamat datang!');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('storefront.home');
    }
}
