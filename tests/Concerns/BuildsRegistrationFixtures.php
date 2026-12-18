<?php

namespace Tests\Concerns;

use App\Models\Customer;
use App\Support\Registration\EmailPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/**
 * Fixture tes registrasi/OTP: skema :memory:, kunci aplikasi tetap, DNS palsu (tanpa jaringan),
 * email palsu (Mail::fake), OTP aktif.
 */
trait BuildsRegistrationFixtures
{
    use BuildsDashboardFixtures;

    /** @var array<string, bool> domain => punya MX */
    protected array $mxDomains = ['kampus.ac.id' => true, 'perusahaan.co.id' => true];

    protected function setUpRegistration(bool $otp = true): void
    {
        $this->buildDashboardSchema();

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        config([
            'app.key'                       => 'base64:' . base64_encode(str_repeat('k', 32)),
            'registration.otp_enabled'      => $otp,
            'registration.otp_since'        => null,
            'registration.email.mx_check'   => true,
            'mail.default'                  => 'array',
        ]);

        Cache::flush();
        RateLimiter::clear('x');
        Mail::fake();

        // DNS palsu: hanya domain di $mxDomains yang punya MX; probe gmail.com selalu ada.
        $this->app->bind(EmailPolicy::class, fn () => new EmailPolicy(function (string $host, string $type) {
            $host = rtrim($host, '.');

            if ($host === 'gmail.com' || ($this->mxDomains[$host] ?? false)) {
                return $type === 'MX' ? [['target' => 'mx.' . $host, 'pri' => 10]] : [];
            }

            return [];
        }));
    }

    protected function unverified(array $attrs = []): Customer
    {
        $c = Customer::create(array_merge([
            'name' => 'Budi Santoso', 'username' => 'budi' . uniqid(), 'email' => 'budi' . uniqid() . '@gmail.com',
            'phone' => '6281290127856', 'password' => 'rahasia-password', 'is_active' => true,
        ], $attrs));

        return $c;
    }

    protected function verified(array $attrs = []): Customer
    {
        $c = $this->unverified($attrs);
        $c->forceFill(['email_verified_at' => now()])->save();

        return $c;
    }

    /** Kode OTP dari email palsu terakhir yang terkirim. */
    protected function lastOtpCode(): string
    {
        $code = null;

        Mail::assertSent(\App\Mail\CustomerEmailOtpMail::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return (string) $code;
    }

    protected function registrationPayload(array $override = []): array
    {
        return array_merge([
            'name'                  => 'Budi Santoso',
            'username'              => 'budi.santoso',
            'email'                 => 'budi.santoso@gmail.com',
            'phone'                 => '0812 9012 7856',
            'password'              => 'rahasia-password',
            'password_confirmation' => 'rahasia-password',
        ], $override);
    }
}
