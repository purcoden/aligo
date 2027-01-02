<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Auth\EmailOtpService;
use App\Services\Auth\StaleUnverifiedCustomers;
use App\Services\Security\TurnstileVerifier;
use App\Support\Phone\RegistrationPhone;
use App\Support\Registration\ClientKey;
use App\Support\Registration\EmailPolicy;
use App\Support\Registration\PendingVerification;
use App\Support\Registration\RegistrationGuard;
use Illuminate\Database\UniqueConstraintViolationException;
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

    public function showLogin(Request $request)
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.home');
        }

        if ($request->query('from') === 'referral') {
            $request->session()->put('url.intended', route('storefront.dashboard.affiliate'));
        }

        ClientKey::ensureDevice($request);

        return view('store.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login'    => 'required|string|max:190',
            'password' => 'required|string',
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        app(TurnstileVerifier::class)->verify($request, 'customer_login', 'login');

        $normalizedLogin = Customer::normalizePhone($data['login']) ?? mb_strtolower(trim($data['login']));
        $key = 'storefront-login:' . sha1($normalizedLogin . '|' . $request->ip());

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

        // OTP aktif: akun yang emailnya belum terbukti TIDAK mendapat sesi login (jadi
        // checkout memperlakukannya sebagai tamu). Kredensial sudah benar di titik ini,
        // sehingga mengarahkan ke halaman kode tidak membocorkan informasi baru.
        if (config('registration.otp_enabled') && ! $customer->hasVerifiedEmail()) {
            return $this->startVerification($request, $customer, 'Verifikasi emailmu untuk melanjutkan.');
        }

        $customer->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        Auth::guard('customer')->login($customer, $request->boolean('remember'));
        $request->session()->regenerate();

        // Setelah login: kembali ke tujuan semula (intended) bila ada, kalau tidak ke dashboard.
        return redirect()->intended(route('storefront.dashboard.index'));
    }

    public function showRegister(Request $request)
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.home');
        }

        if ($request->query('from') === 'referral') {
            $request->session()->put('url.intended', route('storefront.dashboard.affiliate'));
        }

        ClientKey::ensureDevice($request);

        return view('store.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $guard = app(RegistrationGuard::class);

        // Tahap 1: setiap upaya (termasuk yang gagal validasi) dihitung per IP/perangkat.
        $guard->assertCanAttempt($request);

        $request->merge([
            'email'    => EmailPolicy::normalize(is_string($request->input('email')) ? $request->input('email') : ''),
            'username' => trim(is_string($request->input('username')) ? $request->input('username') : ''),
        ]);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:120', 'regex:/^[^\x00-\x1F\x7F<>]+$/u'],
            'username' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-zA-Z0-9._]+$/'],
            'email'    => ['required', 'string', 'max:190'],
            'phone'    => ['required', 'string', 'max:32'],
            'password' => 'required|string|min:8|max:200|confirmed',
        ], CustomerValidation::messages([
            'name.regex'         => 'Nama mengandung karakter yang tidak diizinkan.',
            'username.regex'     => 'Username hanya boleh berisi huruf, angka, titik, dan garis bawah.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]), CustomerValidation::attributes());

        app(TurnstileVerifier::class)->verify($request, 'customer_register', 'cf-turnstile-response');

        // Kebijakan email (disposable/MX/domain). Diperiksa di sini, BUKAN sebagai objek aturan:
        // pesan aturan kustom bentrok dengan pesan generik 'email' di CustomerValidation::messages()
        // (kunci pesan Laravel juga mencocokkan nama atribut "email").
        if (($emailError = app(EmailPolicy::class)->check($data['email'])) !== null) {
            throw ValidationException::withMessages(['email' => $emailError]);
        }

        // Nomor: hanya seluler Indonesia (libphonenumber). Customer::normalizePhone()
        // tidak dipakai di sini karena perilakunya dipakai checkout/fulfillment.
        $parsed = RegistrationPhone::parse($data['phone']);

        if (! $parsed['ok']) {
            throw ValidationException::withMessages(['phone' => $parsed['error']]);
        }

        $phone = $parsed['number'];

        // Tahap 2: batas pendaftaran per IP/perangkat/email/nomor.
        $guard->assertCanRegister($request, $data['email'], $phone);

        // Akun lama yang tak pernah diverifikasi tidak boleh "menduduki" email/nomor orang lain.
        app(StaleUnverifiedCustomers::class)->release($data['email'], $phone, $data['username']);

        $errors = [];
        if (Customer::withTrashed()->where('username', $data['username'])->exists()) {
            $errors['username'] = 'Username sudah dipakai.';
        }
        if (Customer::withTrashed()->where('email', $data['email'])->exists()) {
            $errors['email'] = 'Email sudah dipakai.';
        }
        if (Customer::withTrashed()->where('phone', $phone)->exists()) {
            $errors['phone'] = 'Nomor WhatsApp sudah terdaftar.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $customer = Customer::create([
                'name'     => $data['name'],
                'username' => $data['username'],
                'email'    => $data['email'],
                'phone'    => $phone,
                'password' => $data['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua pendaftaran serentak dengan data yang sama: indeks unik yang menentukan.
            throw ValidationException::withMessages(['email' => 'Email, username, atau nomor WhatsApp sudah dipakai.']);
        }

        $guard->recordRegistration($request, $data['email'], $phone);

        // Kunci atribusi referral (last-click cookie 30 hari) sekali saat registrasi.
        try {
            app(\App\Services\Affiliate\AffiliateService::class)
                ->attributeOnRegister($customer, $request->cookie(\App\Services\Affiliate\AffiliateService::COOKIE_NAME));
        } catch (\Throwable $e) {
            report($e);
        }

        if (config('registration.otp_enabled')) {
            return $this->startVerification($request, $customer, 'Pendaftaran berhasil. Verifikasi emailmu untuk mulai memakai akun.');
        }

        // OTP belum diaktifkan (saklar rilis bertahap): perilaku lama.
        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->intended(route('storefront.dashboard.index'))->with('status', 'Pendaftaran berhasil. Selamat datang!');
    }

    /**
     * Akun belum terverifikasi: simpan sesi "menunggu verifikasi" (BUKAN sesi login),
     * kirim kode bila jedanya sudah lewat, lalu arahkan ke halaman kode. Halaman itu
     * sendiri tidak pernah mengirim kode saat dibuka.
     */
    private function startVerification(Request $request, Customer $customer, string $notice): RedirectResponse
    {
        $request->session()->regenerate();
        PendingVerification::set($request, $customer);

        $result = app(EmailOtpService::class)->issue($customer, 'register', $customer->email, $request);

        $redirect = redirect()->route('storefront.verify-email')->with('otp_notice', $notice);

        return $result->ok() ? $redirect : $redirect->withErrors(['resend' => $result->message()]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('storefront.home');
    }
}
