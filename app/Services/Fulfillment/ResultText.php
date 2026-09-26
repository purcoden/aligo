<?php

namespace App\Services\Fulfillment;

/**
 * Pembersih teks dan validator URL untuk hasil fulfillment.
 *
 * Semua nilai yang berasal dari note provider melewati sini sebelum disimpan
 * atau ditampilkan. Keluaran BUKAN HTML: dirender dengan escaping Blade
 * ({{ }}) atau htmlspecialchars di email.
 */
final class ResultText
{
    /** Karakter kontrol + pengarah/lebar-nol yang dipakai untuk menyamarkan teks. */
    private const INVISIBLE = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u';

    public static function clean(?string $value, int $max = 200): string
    {
        $value = (string) $value;
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace(self::INVISIBLE, '', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return mb_substr(trim($value), 0, $max);
    }

    /**
     * URL https yang aman ditaruh di href. Mengembalikan null bila mencurigakan.
     *
     * @param  array<int, string> $hostAllow domain yang diizinkan (cocok persis atau sub-domain); kosong = semua
     */
    public static function safeUrl(?string $url, array $hostAllow = []): ?string
    {
        $url = rtrim(trim((string) $url), '.,;:)]}\'"');

        if ($url === '' || strlen($url) > 2048 || preg_match('/[\s<>"\'`\\\\\x00-\x1F\x7F]/', $url)) {
            return null;
        }

        if (!preg_match('#^https://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            return null;
        }

        $host = strtolower($parts['host']);

        if (!str_contains($host, '.') || $host === 'localhost'
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || !preg_match('/^[a-z0-9.\-]+$/', $host)) {
            return null;
        }

        if ($hostAllow !== []) {
            $allowed = false;

            foreach ($hostAllow as $domain) {
                $domain = strtolower(ltrim((string) $domain, '.'));

                if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                    $allowed = true;
                    break;
                }
            }

            if (!$allowed) {
                return null;
            }
        }

        return $url;
    }

    /** Semua kandidat URL https di dalam teks (belum divalidasi). @return array<int, string> */
    public static function urlCandidates(string $text): array
    {
        preg_match_all('#https://[^\s<>"\'`|]+#i', $text, $m);

        return $m[0] ?? [];
    }
}
