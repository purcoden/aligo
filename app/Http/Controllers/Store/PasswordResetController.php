<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use App\Support\CustomerValidation;

/**
 * Lupa kata sandi untuk pelanggan storefront — guard 'customer', broker
 * 'customers' (config('auth.passwords.customers'), sudah disiapkan tapi
 * belum dipakai sebelum ini).
 *
 * Alurnya token standar Laravel (Password facade), BUKAN kode OTP: token
 * acak 60 karakter dikirim lewat link email, di-hash di database, dan
 * kedaluwarsa dalam 60 menit (config('auth.passwords.customers.expire')).
 * Tidak ada jalur di sini yang membocorkan APAKAH suatu email terdaftar —
 * pesan yang ditampilkan sama persis baik email ditemukan maupun tidak,
 * supaya endpoint ini tidak bisa dipakai mengecek daftar pelanggan.
 */
class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        return view('store.auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => 'required|email|max:190',
        ], CustomerValidation::messages(), CustomerValidation::attributes());

        // Rate limit di level request, terpisah dari throttle bawaan broker
        // (yang membatasi PEMBUATAN TOKEN per email). Ini membatasi per IP,
        // supaya satu alamat tidak bisa dijadikan sasaran spam permintaan
        // reset dari banyak email berbeda oleh satu pengirim.
        $key = 'password-reset:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }

        RateLimiter::hit($key, 300);

        // Batas per alamat email, di luar batas per IP: tanpa ini satu email
        // korban bisa dibanjiri tautan reset dari banyak IP. Responsnya
        // sengaja tetap sama (pesan generik) supaya tidak jadi alat enumerasi
        // akun; permintaan berlebih cukup tidak diteruskan ke broker.
        $emailKey = 'password-reset-email:' . sha1(mb_strtolower(trim($data['email'])));

        if (RateLimiter::tooManyAttempts($emailKey, 3)) {
            return redirect()->route('storefront.password.sent', ['email' => $data['email']])
                ->with('status', self::genericMessage($data['email']));
        }

        RateLimiter::hit($emailKey, 900);

        // Status hasil (berhasil dikirim / email tidak ditemukan / dilempar
        // ke sini SENGAJA tidak dibedakan di response: pesan yang ditampilkan
        // selalu sama. Membedakannya berarti endpoint ini bisa dipakai
        // mengecek satu per satu email mana yang terdaftar sebagai pelanggan.
        Password::broker('customers')->sendResetLink(
            $request->only('email'),
        );

        // Halaman tersendiri (bukan popup di halaman yang sama) — email ikut
        // di query string (sama seperti showReset() di bawah) supaya
        // pesannya tetap utuh kalau halaman ini di-refresh, bukan cuma
        // mengandalkan flash session yang hanya bertahan satu request.
        return redirect()->route('storefront.password.sent', ['email' => $data['email']])
            ->with('status', self::genericMessage($data['email']));
    }

    /** Pesan hasil kirim tautan reset — SENGAJA sama persis baik email
     *  ditemukan maupun tidak, lihat catatan di sendResetLink(). */
    private static function genericMessage(string $email): string
    {
        return "Bila email {$email} terdaftar, tautan reset kata sandi sudah dikirim. Cek juga folder spam.";
    }

    public function showSent(Request $request): View
    {
        $email = $request->query('email', '');

        return view('store.auth.forgot-password-sent', [
            'email'   => $email,
            'message' => session('status', self::genericMessage($email)),
        ]);
    }

    public function showReset(Request $request, string $token): View
    {
        return view('store.auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token'                 => 'required|string',
            'email'                 => 'required|email',
            'password'              => 'required|string|min:8|confirmed',
        ], CustomerValidation::messages([
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]), CustomerValidation::attributes());

        $status = Password::broker('customers')->reset(
            $data,
            function (Customer $customer, string $password) {
                $customer->forceFill(['password' => $password])->save();

                // Token reset hanya terkirim ke emailnya: reset yang sukses membuktikan
                // pemilik menguasai alamat itu, jadi email ditandai terverifikasi.
                $customer->markEmailAsVerified();

                // Login otomatis setelah reset berhasil: pelanggan baru saja
                // membuktikan kepemilikan email lewat token, memaksanya
                // mengetik ulang sandi baru di halaman /masuk cuma menambah
                // gesekan tanpa menambah keamanan.
                Auth::guard('customer')->login($customer);
                request()->session()->regenerate();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Di sini boleh spesifik (token tidak valid/kedaluwarsa): pelanggan
            // sudah membuka link dari emailnya sendiri, jadi menyebut alasan
            // gagal bukan lagi celah pembocor informasi seperti di sendResetLink().
            throw ValidationException::withMessages([
                'email' => CustomerValidation::passwordResetStatus($status),
            ]);
        }

        return redirect()->route('storefront.home')
            ->with('status', 'Kata sandi berhasil diubah. Anda sudah masuk.');
    }
}
