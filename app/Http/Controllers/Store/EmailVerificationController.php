<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerEmailVerification as Verification;
use App\Services\Auth\EmailOtpService;
use App\Services\Auth\OtpResult;
use App\Support\CustomerValidation;
use App\Support\Registration\ClientKey;
use App\Support\Registration\PendingVerification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Halaman kode OTP.
 *
 *  - Pendaftaran / login akun belum terverifikasi: pengguna BELUM punya sesi login,
 *    hanya sesi "menunggu verifikasi" (PendingVerification). Kode yang benar baru
 *    mengubahnya menjadi sesi login.
 *  - Ganti email dari profil: pengguna sudah login; email baru baru berlaku setelah
 *    kodenya benar (ProfileEmail* di bawah).
 *
 * Membuka halaman TIDAK PERNAH mengirim kode; pengiriman hanya lewat tombol kirim
 * ulang (POST) dengan cooldown dan batas laju di EmailOtpService.
 */
class EmailVerificationController extends Controller
{
    public function __construct(private readonly EmailOtpService $otp) {}

    // ------------------------------------------------------------------ daftar / login

    public function show(Request $request): View|RedirectResponse
    {
        $customer = PendingVerification::customer($request);

        if ($customer === null) {
            return redirect()->route('storefront.login');
        }

        ClientKey::ensureDevice($request);

        return view('store.auth.verify-email', $this->viewData($customer, Verification::PURPOSE_REGISTER, [
            'verifyUrl' => route('storefront.verify-email.submit'),
            'resendUrl' => route('storefront.verify-email.resend'),
            'changeUrl' => route('storefront.verify-email.change'),
            'email'     => $customer->email,
        ]));
    }

    public function verify(Request $request): RedirectResponse
    {
        $customer = PendingVerification::customer($request);

        if ($customer === null) {
            return redirect()->route('storefront.login');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:16']], CustomerValidation::messages(), ['code' => 'Kode']);

        $result = $this->otp->verify($customer, Verification::PURPOSE_REGISTER, $data['code'], $request);

        if ($result->status !== OtpResult::VERIFIED) {
            return back()->withErrors(['code' => $result->message()]);
        }

        PendingVerification::clear($request);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        $customer->forceFill(['last_login_at' => now(), 'last_login_ip' => substr(ClientKey::ip($request), 0, 45)])->save();

        return redirect()->route('storefront.dashboard.index')->with('status', 'Email berhasil diverifikasi. Selamat datang!');
    }

    public function resend(Request $request): RedirectResponse
    {
        $customer = PendingVerification::customer($request);

        if ($customer === null) {
            return redirect()->route('storefront.login');
        }

        $result = $this->otp->issue($customer, Verification::PURPOSE_REGISTER, $customer->email, $request);

        return $result->ok()
            ? back()->with('otp_notice', $result->message())
            : back()->withErrors(['resend' => $result->message()]);
    }

    /**
     * "Email salah?": akun yang belum terverifikasi dan belum punya transaksi dihapus
     * dan pengguna kembali ke formulir daftar (data selain kata sandi terisi ulang).
     */
    public function change(Request $request): RedirectResponse
    {
        $customer = PendingVerification::customer($request);

        if ($customer === null) {
            return redirect()->route('storefront.register');
        }

        $keep = ['name' => $customer->name, 'username' => $customer->username, 'phone' => $customer->phone];

        if (! $customer->transactions()->exists()) {
            // Riwayat kirim dipertahankan (hanya dinonaktifkan) agar kuota OTP per email/global tidak ter-reset.
            Verification::query()->where('customer_id', $customer->getKey())->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
            $customer->forceDelete();
            \App\Support\Auth\ResetTokens::forgetCustomer($customer->email);
        }

        PendingVerification::clear($request);

        return redirect()->route('storefront.register')
            ->withInput($keep)
            ->with('status', 'Silakan daftar ulang dengan alamat email yang benar.');
    }

    // ----------------------------------------------------------------------- ganti email

    public function showEmailChange(Request $request): View|RedirectResponse
    {
        $customer = $this->customer();
        $pending  = $this->pendingChange($customer);

        if ($pending === null) {
            return redirect()->route('storefront.dashboard.profile');
        }

        return view('store.dashboard.verify-email', $this->viewData($customer, Verification::PURPOSE_EMAIL_CHANGE, [
            'verifyUrl' => route('storefront.dashboard.profile.email.submit'),
            'resendUrl' => route('storefront.dashboard.profile.email.resend'),
            'changeUrl' => route('storefront.dashboard.profile.email.cancel'),
            'email'     => $pending->email,
        ]));
    }

    public function verifyEmailChange(Request $request): RedirectResponse
    {
        $customer = $this->customer();

        if ($this->pendingChange($customer) === null) {
            return redirect()->route('storefront.dashboard.profile');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:16']], CustomerValidation::messages(), ['code' => 'Kode']);

        $result = $this->otp->verify($customer, Verification::PURPOSE_EMAIL_CHANGE, $data['code'], $request);

        if ($result->status !== OtpResult::VERIFIED) {
            return back()->withErrors(['code' => $result->message()]);
        }

        return redirect()->route('storefront.dashboard.profile')->with('status', 'Email berhasil diganti dan diverifikasi.');
    }

    public function resendEmailChange(Request $request): RedirectResponse
    {
        $customer = $this->customer();
        $pending  = $this->pendingChange($customer);

        if ($pending === null) {
            return redirect()->route('storefront.dashboard.profile');
        }

        $result = $this->otp->issue($customer, Verification::PURPOSE_EMAIL_CHANGE, $pending->email, $request);

        return $result->ok()
            ? back()->with('otp_notice', $result->message())
            : back()->withErrors(['resend' => $result->message()]);
    }

    public function cancelEmailChange(Request $request): RedirectResponse
    {
        // Permintaan yang belum dipakai dihapus: halaman kode tidak boleh muncul lagi.
        Verification::query()
            ->where('customer_id', $this->customer()->getKey())
            ->where('purpose', Verification::PURPOSE_EMAIL_CHANGE)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => now()]);

        return redirect()->route('storefront.dashboard.profile')->with('status', 'Penggantian email dibatalkan.');
    }

    // ------------------------------------------------------------------------ pembantu

    /** Permintaan ganti email yang masih berlaku (kode aktif atau masih dalam jendela kirim ulang). */
    private function pendingChange(Customer $customer): ?Verification
    {
        return Verification::query()
            ->where('customer_id', $customer->getKey())
            ->where('purpose', Verification::PURPOSE_EMAIL_CHANGE)
            ->where('delivery_status', Verification::DELIVERY_SENT)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->where('created_at', '>=', now()->subHours(2))
            ->orderByDesc('id')
            ->first();
    }

    /** @param array<string, mixed> $extra */
    private function viewData(Customer $customer, string $purpose, array $extra): array
    {
        $status = $this->otp->status($customer, $purpose);

        return $extra + [
            'customer' => $customer,
            'status'   => $status,
            'ttl'      => (int) config('registration.otp.ttl_minutes'),
            'length'   => (int) config('registration.otp.length'),
            'replyTo'  => config('registration.mail.reply_to'),
        ];
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = Auth::guard('customer')->user();

        return $customer;
    }
}
