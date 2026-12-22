<?php

namespace App\Services\Auth;

use App\Mail\CustomerEmailOtpMail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification as Verification;
use App\Support\Registration\ClientKey;
use App\Support\Registration\EmailPolicy;
use App\Support\SafeMailLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * OTP verifikasi email: pembuatan, pengiriman, dan pemeriksaan kode.
 *
 * Pertahanan berlapis (parameter di config('registration')):
 *  - kode 6 digit dari CSPRNG, disimpan sebagai HMAC (bukan kode), sekali pakai,
 *    kedaluwarsa 10 menit, satu kode aktif per akun+tujuan;
 *  - 5 salah per kode lalu kode hangus; 5 kode hangus dalam 1 jam mengunci akun 30 menit;
 *  - cooldown kirim ulang bertahap (60/120/300 dtk), batas kirim per email, per akun,
 *    per IP, per perangkat (cookie), dan GLOBAL (pemanasan reputasi domain pengirim);
 *  - batas percobaan verifikasi per IP, per akun, dan per perangkat;
 *  - log aman: tidak pernah memuat kode, hanya domain email dan nama kelas error.
 *
 * Email dikirim SINKRON (pola email transaksi lain; worker antrean production tidak
 * terverifikasi). Kegagalan kirim tidak menghabiskan kuota kirim per email/akun.
 */
class EmailOtpService
{
    /** Kirim kode baru (atau tolak dengan alasan yang jelas). */
    public function issue(Customer $customer, string $purpose, string $email, Request $request): OtpResult
    {
        $email  = EmailPolicy::normalize($email);
        $cfg    = config('registration.otp');
        $lim    = config('registration.limits');
        $ip     = ClientKey::ip($request);
        $device = ClientKey::device($request);

        // Kunci atomik per akun+tujuan & per email untuk mencegah race condition
        // pada request OTP paralel (concurrent requests tidak bisa menembus cooldown/kuota).
        $custLockKey  = 'otp-issue-lock:cust:' . $customer->getKey() . ':' . $purpose;
        $emailLockKey = 'otp-issue-lock:email:' . sha1($email);

        if (! Cache::add($custLockKey, 1, 10)) {
            return OtpResult::make(OtpResult::COOLDOWN, 10);
        }

        if (! Cache::add($emailLockKey, 1, 10)) {
            Cache::forget($custLockKey);

            return OtpResult::make(OtpResult::COOLDOWN, 10);
        }

        try {
            return $this->issueLocked($customer, $purpose, $email, $request, $cfg, $lim, $ip, $device);
        } finally {
            Cache::forget($emailLockKey);
            Cache::forget($custLockKey);
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<string, mixed>  $lim
     */
    private function issueLocked(
        Customer $customer,
        string $purpose,
        string $email,
        Request $request,
        array $cfg,
        array $lim,
        string $ip,
        ?string $device,
    ): OtpResult {

        if (($left = $this->lockedFor($customer, $purpose)) > 0) {
            return OtpResult::make(OtpResult::LOCKED, $left);
        }

        if (($wait = $this->cooldownRemaining($customer, $purpose)) > 0) {
            return OtpResult::make(OtpResult::COOLDOWN, $wait);
        }

        // Per IP dan per perangkat (cookie hanya pelengkap; IP tetap berlaku).
        $rate = [
            ['otp-resend:ip:' . $ip, (int) $lim['resend_ip_hourly']],
            $device ? ['otp-resend:dev:' . $device, (int) $lim['resend_device_hourly']] : null,
        ];

        foreach (array_filter($rate) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return OtpResult::make(OtpResult::LIMITED, RateLimiter::availableIn($key));
            }
        }

        // Per email / per akun / global (dari riwayat kirim yang SUKSES).
        $sent = fn () => Verification::query()->where('delivery_status', Verification::DELIVERY_SENT);

        foreach ([
            [$sent()->where('email', $email), 3600, (int) $cfg['per_email_hourly'], OtpResult::LIMITED],
            [$sent()->where('email', $email), 86400, (int) $cfg['per_email_daily'], OtpResult::LIMITED],
            [$sent()->where('customer_id', $customer->getKey()), 3600, (int) $cfg['per_customer_hourly'], OtpResult::LIMITED],
            [$sent(), 3600, (int) $cfg['global_hourly'], OtpResult::BUSY],
            [$sent(), 86400, (int) $cfg['global_daily'], OtpResult::BUSY],
        ] as [$query, $window, $max, $status]) {
            $since = now()->subSeconds($window);
            $count = (clone $query)->where('sent_at', '>=', $since)->count();

            if ($count >= $max) {
                $oldest = (clone $query)->where('sent_at', '>=', $since)->orderBy('sent_at')->first();
                $retry  = $oldest ? (int) ceil($oldest->sent_at->copy()->addSeconds($window)->diffInSeconds(now(), true)) : 60;

                return OtpResult::make($status, max(30, $retry));
            }
        }

        // Setiap upaya yang lolos pemeriksaan di atas dihitung ke pembatas IP/perangkat
        // (termasuk yang gagal kirim) supaya tidak bisa dipakai menghajar server email.
        foreach (array_filter($rate) as [$key, $max]) {
            RateLimiter::hit($key, 3600);
        }

        $code = str_pad((string) random_int(0, (10 ** (int) $cfg['length']) - 1), (int) $cfg['length'], '0', STR_PAD_LEFT);

        $row = Verification::query()->forceCreate([
            'customer_id'     => $customer->getKey(),
            'purpose'         => $purpose,
            'email'           => $email,
            'code_hash'       => $this->hash($code, $customer, $purpose, $email),
            'attempts'        => 0,
            'delivery_status' => Verification::DELIVERY_SENT,
            'sent_at'         => now(),
            'expires_at'      => now()->addMinutes((int) $cfg['ttl_minutes']),
            'ip'              => substr($ip, 0, 45),
            'device_hash'     => $device,
        ]);

        try {
            Mail::to($email)->send(new CustomerEmailOtpMail(
                code: $code,
                ttlMinutes: (int) $cfg['ttl_minutes'],
                recipientName: (string) $customer->name,
                purpose: $purpose,
                idempotencyKey: 'otp-'.$row->getKey(),
            ));
        } catch (Throwable $e) {
            // Gagal kirim: baris ditandai gagal dan dibatalkan (tidak menghabiskan kuota,
            // kode lama yang masih berlaku tidak disentuh). Kode TIDAK dicatat.
            $row->forceFill([
                'delivery_status' => Verification::DELIVERY_FAILED,
                'delivery_error'  => substr(class_basename($e), 0, 120),
                'invalidated_at'  => now(),
            ])->save();

            SafeMailLog::error('registration.otp.send_failed', $e, [
                'customer_id' => $customer->getKey(),
                'purpose'     => $purpose,
                'domain'      => ClientKey::domainOnly($email),
            ]);

            return OtpResult::make(OtpResult::SEND_FAILED);
        }

        // Kode lama menjadi tidak berlaku HANYA setelah kode baru terkirim.
        Verification::query()
            ->where('customer_id', $customer->getKey())
            ->where('purpose', $purpose)
            ->where('id', '<', $row->getKey())
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => now()]);

        Log::info('registration.otp.sent', [
            'customer_id' => $customer->getKey(),
            'purpose'     => $purpose,
            'domain'      => ClientKey::domainOnly($email),
        ]);

        return OtpResult::make(OtpResult::SENT, $this->cooldownRemaining($customer, $purpose), 0, (int) $cfg['ttl_minutes'] * 60);
    }

    /** Periksa kode. Bila benar, terapkan efeknya (verifikasi akun / ganti email). */
    public function verify(Customer $customer, string $purpose, string $input, Request $request): OtpResult
    {
        $cfg = config('registration.otp');
        $lim = config('registration.limits');
        $ip  = ClientKey::ip($request);
        $dev = ClientKey::device($request);

        $buckets = array_filter([
            ['otp-verify:ip:' . $ip, $lim['verify_ip']],
            ['otp-verify:cust:' . $customer->getKey(), $lim['verify_customer']],
            $dev ? ['otp-verify:dev:' . $dev, $lim['verify_device']] : null,
        ]);

        foreach ($buckets as [$key, $rule]) {
            if (RateLimiter::tooManyAttempts($key, (int) $rule['attempts'])) {
                return OtpResult::make(OtpResult::LIMITED, RateLimiter::availableIn($key));
            }
        }

        // Setiap percobaan (benar maupun salah) dihitung.
        foreach ($buckets as [$key, $rule]) {
            RateLimiter::hit($key, (int) $rule['seconds']);
        }

        if (($left = $this->lockedFor($customer, $purpose)) > 0) {
            return OtpResult::make(OtpResult::LOCKED, $left);
        }

        $code = preg_replace('/\s+/', '', $input) ?? '';

        if (! preg_match('/^\d{' . (int) $cfg['length'] . '}$/', $code)) {
            return OtpResult::make(OtpResult::INVALID);
        }

        $result = DB::transaction(function () use ($customer, $purpose, $code, $cfg) {
            /** @var Verification|null $row */
            $row = Verification::query()
                ->where('customer_id', $customer->getKey())
                ->where('purpose', $purpose)
                ->where('delivery_status', Verification::DELIVERY_SENT)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return OtpResult::make(OtpResult::EXPIRED);
            }

            if ($row->expires_at->isPast()) {
                $row->forceFill(['invalidated_at' => now()])->save();

                return OtpResult::make(OtpResult::EXPIRED);
            }

            if ($row->attempts >= (int) $cfg['max_attempts']) {
                $row->forceFill(['invalidated_at' => now()])->save();

                return OtpResult::make(OtpResult::INVALID);
            }

            // OTP registrasi/login terikat ke email saat dikirim: bila email akun diubah
            // (mis. oleh admin) setelah itu, kode lama tidak boleh memverifikasi email baru.
            if ($purpose !== Verification::PURPOSE_EMAIL_CHANGE
                && $row->email !== EmailPolicy::normalize((string) $customer->email)) {
                $row->forceFill(['invalidated_at' => now()])->save();

                return OtpResult::make(OtpResult::EXPIRED);
            }

            $expected = $this->hash($code, $customer, $purpose, $row->email);

            if (! hash_equals($row->code_hash, $expected)) {
                $attempts = $row->attempts + 1;
                $row->forceFill([
                    'attempts'       => $attempts,
                    'invalidated_at' => $attempts >= (int) $cfg['max_attempts'] ? now() : null,
                ])->save();

                return OtpResult::make(OtpResult::INVALID, 0, (int) $cfg['max_attempts'] - $attempts);
            }

            $row->forceFill(['consumed_at' => now()])->save();

            return $this->apply($customer, $row);
        });

        // Hanya pembatas AKUN yang dibersihkan saat sukses. Pembatas IP/perangkat sengaja
        // dibiarkan: penyerang dengan akun sendiri tidak boleh mereset hitungan IP-nya
        // dengan memverifikasi akunnya sambil menebak kode akun korban.
        if ($result->status === OtpResult::VERIFIED) {
            RateLimiter::clear('otp-verify:cust:' . $customer->getKey());
        }

        return $result;
    }

    /** Status untuk halaman verifikasi (hitung mundur) — TIDAK mengirim apa pun. */
    public function status(Customer $customer, string $purpose): array
    {
        $active = Verification::query()->active()
            ->where('customer_id', $customer->getKey())->where('purpose', $purpose)
            ->orderByDesc('id')->first();

        return [
            'has_code'  => $active !== null,
            'expires_in' => $active ? max(0, (int) now()->diffInSeconds($active->expires_at, false)) : 0,
            'resend_in' => $this->cooldownRemaining($customer, $purpose),
            'locked_for' => $this->lockedFor($customer, $purpose),
            'email'     => $active?->email,
        ];
    }

    public function cooldownRemaining(Customer $customer, string $purpose): int
    {
        $recent = Verification::query()
            ->where('customer_id', $customer->getKey())->where('purpose', $purpose)
            ->where('delivery_status', Verification::DELIVERY_SENT)
            ->where('sent_at', '>=', now()->subHour())
            ->orderByDesc('sent_at')->orderByDesc('id')
            ->get(['sent_at']);

        if ($recent->isEmpty()) {
            return 0;
        }

        $steps = array_values((array) config('registration.otp.cooldown_steps', [60]));
        $wait  = $steps[min($recent->count() - 1, count($steps) - 1)];
        $until = $recent->first()->sent_at->copy()->addSeconds((int) $wait);

        return max(0, (int) ceil(now()->diffInSeconds($until, false)));
    }

    /** Sisa detik kunci akun (0 = tidak terkunci). */
    public function lockedFor(Customer $customer, string $purpose): int
    {
        $cfg = config('registration.otp');

        $exhausted = Verification::query()
            ->where('customer_id', $customer->getKey())->where('purpose', $purpose)
            ->where('attempts', '>=', (int) $cfg['max_attempts'])
            ->whereNull('consumed_at')
            ->where('updated_at', '>=', now()->subHour())
            ->orderByDesc('updated_at')
            ->get(['updated_at']);

        if ($exhausted->count() < (int) $cfg['lock_after_exhausted']) {
            return 0;
        }

        $until = $exhausted->first()->updated_at->copy()->addMinutes((int) $cfg['lock_minutes']);

        return max(0, (int) ceil(now()->diffInSeconds($until, false)));
    }

    /** Efek kode benar: verifikasi akun, atau ganti email (bila belum dipakai akun lain). */
    private function apply(Customer $customer, Verification $row): OtpResult
    {
        if ($row->purpose === Verification::PURPOSE_EMAIL_CHANGE) {
            $taken = Customer::query()->withTrashed()
                ->where('email', $row->email)->whereKeyNot($customer->getKey())->exists();

            if ($taken) {
                return OtpResult::make(OtpResult::TAKEN);
            }

            $previousEmail = $customer->email;

            $customer->forceFill(['email' => $row->email, 'email_verified_at' => now()])->save();
            \App\Support\Auth\ResetTokens::forgetCustomer($previousEmail);

            return OtpResult::make(OtpResult::VERIFIED);
        }

        $customer->markEmailAsVerified();

        return OtpResult::make(OtpResult::VERIFIED);
    }

    private function hash(string $code, Customer $customer, string $purpose, string $email): string
    {
        return hash_hmac('sha256', $code . '|' . $customer->getKey() . '|' . $purpose . '|' . $email, (string) config('app.key'));
    }
}
