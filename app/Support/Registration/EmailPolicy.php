<?php

namespace App\Support\Registration;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Propaganistas\LaravelDisposableEmail\DisposableDomains;
use Throwable;

/**
 * Kebijakan email pendaftaran (hybrid | allowlist | blocklist), diatur di
 * config('registration.email'). Hanya MENURUNKAN risiko spam/disposable — domain
 * populer BUKAN bukti pemilik menguasai alamatnya; satu-satunya bukti adalah OTP.
 *
 * Urutan: normalisasi → sintaks → daftar tolak manual → daftar izin manual →
 * disposable (paket + daftar cadangan di config) → kebijakan domain → MX.
 */
class EmailPolicy
{
    /** @var (Closure(string, string): array<int, mixed>|false|null)|null */
    private ?Closure $dnsResolver;

    /** @param (Closure(string, string): array<int, mixed>|false|null)|null $dnsResolver fn(host, 'MX'|'A'|'AAAA') */
    public function __construct(?Closure $dnsResolver = null)
    {
        $this->dnsResolver = $dnsResolver;
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function domainOf(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : substr($email, $at + 1);
    }

    /** @return string|null pesan kesalahan (Indonesia), null bila lolos */
    public function check(string $email): ?string
    {
        $email  = self::normalize($email);
        $cfg    = config('registration.email');
        $domain = self::domainOf($email);

        // 1) sintaks & panjang. Hanya ASCII (tanpa IDN/homograf) pada tahap ini.
        if ($email === ''
            || strlen($email) > (int) $cfg['max_length']
            || preg_match('/[^\x21-\x7E]/', $email)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen(substr($email, 0, strrpos($email, '@'))) > 64
            || ! str_contains($domain, '.')) {
            return 'Format email tidak valid.';
        }

        // 2) override manual
        if (in_array($domain, array_map('strtolower', (array) $cfg['always_deny']), true)) {
            return 'Domain email ini tidak diterima. Gunakan email lain.';
        }

        if (in_array($domain, array_map('strtolower', (array) $cfg['always_allow']), true)) {
            return null;
        }

        // 3) disposable / temporary
        if (($cfg['disposable_check'] ?? true) && $this->isDisposable($email, $domain)) {
            return 'Email sementara (disposable) tidak diterima. Gunakan email aktif milikmu.';
        }

        // 4) kebijakan domain
        $trusted = $this->isTrusted($domain);

        return match (strtolower((string) $cfg['policy'])) {
            'allowlist' => $trusted ? null : 'Gunakan email dari penyedia umum seperti Gmail, Outlook, Yahoo, atau iCloud.',
            'blocklist' => null,
            default     => $trusted || ! ($cfg['mx_check'] ?? true) || $this->domainCanReceiveMail($domain)
                ? null
                : 'Domain email tidak dapat menerima email. Periksa penulisan alamatmu.',
        };
    }

    public function isTrusted(string $domain): bool
    {
        return in_array(strtolower($domain), array_map('strtolower', (array) config('registration.email.trusted_domains')), true);
    }

    public function isDisposable(string $email, ?string $domain = null): bool
    {
        $domain ??= self::domainOf($email);

        // Daftar cadangan di config: tetap melindungi bila daftar paket belum diunduh/gagal diperbarui.
        foreach ((array) config('registration.email.fallback_disposable', []) as $blocked) {
            $blocked = strtolower((string) $blocked);

            if ($domain === $blocked || str_ends_with($domain, '.' . $blocked)) {
                return true;
            }
        }

        try {
            return (bool) app(DisposableDomains::class)->isDisposable($email);
        } catch (Throwable $e) {
            report($e);

            return false; // daftar tidak tersedia: jangan memblokir pengguna sah
        }
    }

    /**
     * MX (atau A/AAAA sebagai cadangan) untuk domain non-tepercaya. Hasil di-cache.
     * Bila resolver DNS server sendiri tampak bermasalah (domain probe pun gagal),
     * pemeriksaan DILEWATI (fail-open) dan tidak di-cache.
     */
    public function domainCanReceiveMail(string $domain): bool
    {
        $cfg = config('registration.email');
        $key = 'registration:mx:' . sha1($domain);

        $cached = Cache::get($key);
        if ($cached !== null) {
            return (bool) $cached;
        }

        if ($this->hasRecords($domain)) {
            Cache::put($key, 1, now()->addHours((int) $cfg['mx_cache_hours']));

            return true;
        }

        // Tidak ada record: pastikan resolver kita sehat sebelum menolak.
        if (! $this->hasRecords((string) $cfg['dns_probe_domain'])) {
            return true;
        }

        Cache::put($key, 0, now()->addHours((int) $cfg['mx_negative_hours']));

        return false;
    }

    private function hasRecords(string $domain): bool
    {
        foreach (['MX', 'A', 'AAAA'] as $type) {
            $records = $this->resolve($domain, $type);

            if (is_array($records) && $records !== []) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, mixed>|false|null */
    private function resolve(string $host, string $type): array|false|null
    {
        if ($this->dnsResolver !== null) {
            return ($this->dnsResolver)($host, $type);
        }

        $constant = ['MX' => DNS_MX, 'A' => DNS_A, 'AAAA' => DNS_AAAA][$type];

        return @dns_get_record(Str::finish($host, '.'), $constant);
    }
}
