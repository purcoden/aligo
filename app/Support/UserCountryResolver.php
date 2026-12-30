<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Resolver negara & mata uang aktif untuk Country Selector Navbar ALIGO.
 *
 * Prioritas resolusi:
 * 1. Pilihan manual tersimpan (session `aligo_country` / cookie `aligo_country`) -> SELALU menang.
 * 2. Automatic Country Detection multi-sinyal (header geo CDN `CF-IPCountry` / `X-Country-Code`
 *    + `Accept-Language`), bukan hanya IP semata.
 * 3. Default pengunjung Indonesia: `ID / IDR`.
 */
class UserCountryResolver
{
    public const COOKIE_NAME = 'aligo_country';
    public const SESSION_KEY = 'aligo_country';
    public const SESSION_MANUAL_KEY = 'aligo_country_manual';

    /** @var array<string, array{code: string, name: string, currency: string, symbol: string, label: string}> */
    public const OPTIONS = [
        'ID' => [
            'code'     => 'ID',
            'name'     => 'Indonesia',
            'currency' => 'IDR',
            'symbol'   => 'Rp',
            'label'    => 'ID / IDR',
        ],
        'MY' => [
            'code'     => 'MY',
            'name'     => 'Malaysia',
            'currency' => 'MYR',
            'symbol'   => 'RM',
            'label'    => 'MY / MYR',
        ],
        'TH' => [
            'code'     => 'TH',
            'name'     => 'Thailand',
            'currency' => 'THB',
            'symbol'   => '฿',
            'label'    => 'TH / THB',
        ],
        'SG' => [
            'code'     => 'SG',
            'name'     => 'Singapore',
            'currency' => 'SGD',
            'symbol'   => 'S$',
            'label'    => 'SG / SGD',
        ],
        'JP' => [
            'code'     => 'JP',
            'name'     => 'Japan',
            'currency' => 'JPY',
            'symbol'   => '¥',
            'label'    => 'JP / JPY',
        ],
        'KR' => [
            'code'     => 'KR',
            'name'     => 'South Korea',
            'currency' => 'KRW',
            'symbol'   => '₩',
            'label'    => 'KR / KRW',
        ],
    ];

    /** @return array<int, string> */
    public static function supportedCodes(): array
    {
        return array_keys(self::OPTIONS);
    }

    public static function isSupported(?string $code): bool
    {
        $upper = strtoupper(trim((string) ($code ?? '')));

        return $upper !== '' && isset(self::OPTIONS[$upper]);
    }

    /**
     * Daftar 6 opsi negara untuk dropdown navbar.
     *
     * @return array<string, array{code: string, name: string, currency: string, symbol: string, label: string}>
     */
    public static function options(): array
    {
        return self::OPTIONS;
    }

    /**
     * Resolusi negara aktif untuk request saat ini.
     *
     * @return array{code: string, name: string, currency: string, symbol: string, label: string, source: string, is_manual: bool}
     */
    public static function resolve(?Request $request = null): array
    {
        $request ??= request();

        // 1. Pilihan manual dari session (prioritas tertinggi)
        if ($request->hasSession()) {
            $sessionCode = strtoupper(trim((string) $request->session()->get(self::SESSION_KEY, '')));
            if (self::isSupported($sessionCode)) {
                return self::OPTIONS[$sessionCode] + [
                    'source'    => 'manual',
                    'is_manual' => true,
                ];
            }
        }

        // 2. Pilihan manual persisten dari cookie
        $cookieCode = strtoupper(trim((string) $request->cookie(self::COOKIE_NAME, '')));
        if (self::isSupported($cookieCode)) {
            return self::OPTIONS[$cookieCode] + [
                'source'    => 'manual',
                'is_manual' => true,
            ];
        }

        // 3. Rekomendasi otomatis multi-sinyal (geo CDN + Accept-Language)
        $detected = self::detectAutomatic($request);
        if ($detected !== null) {
            return self::OPTIONS[$detected['code']] + [
                'source'    => $detected['source'],
                'is_manual' => false,
            ];
        }

        // 4. Default pengunjung Indonesia: ID / IDR
        return self::OPTIONS['ID'] + [
            'source'    => 'default',
            'is_manual' => false,
        ];
    }

    /**
     * Deteksi negara otomatis menggunakan kombinasi sinyal geo CDN & Accept-Language
     * (tidak bergantung pada IP semata).
     *
     * @return array{code: string, source: string}|null
     */
    public static function detectAutomatic(Request $request): ?array
    {
        // Sinyal A: Header Geo CDN (Cloudflare CF-IPCountry / proxy X-Country-Code)
        $geo = null;
        foreach (['CF-IPCountry', 'X-Country-Code'] as $header) {
            $val = strtoupper(trim((string) $request->header($header, '')));
            if (self::isSupported($val)) {
                $geo = $val;
                break;
            }
        }

        // Sinyal B: Accept-Language browser
        $lang = self::detectFromAcceptLanguage((string) $request->header('Accept-Language', ''));

        // Jika sinyal geo eksplisit tersedia, gunakan sebagai rekomendasi awal
        // (kecuali jika geo tidak ada, jatuh ke Accept-Language).
        if ($geo !== null) {
            return ['code' => $geo, 'source' => $lang === $geo ? 'auto_geo_lang' : 'auto_geo'];
        }

        if ($lang !== null) {
            return ['code' => $lang, 'source' => 'auto_lang'];
        }

        return null;
    }

    public static function detectFromAcceptLanguage(string $header): ?string
    {
        $raw = strtolower(trim($header));
        if ($raw === '') {
            return null;
        }

        $parts = array_map('trim', explode(',', $raw));
        foreach ($parts as $part) {
            $tag = trim(explode(';', $part)[0] ?? '');
            if ($tag === '') {
                continue;
            }
            if ($tag === 'id' || str_starts_with($tag, 'id-')) {
                return 'ID';
            }
            if ($tag === 'ms' || str_starts_with($tag, 'ms-my') || str_ends_with($tag, '-my')) {
                return 'MY';
            }
            if ($tag === 'th' || str_starts_with($tag, 'th-')) {
                return 'TH';
            }
            if (str_ends_with($tag, '-sg')) {
                return 'SG';
            }
            if ($tag === 'ja' || str_starts_with($tag, 'ja-')) {
                return 'JP';
            }
            if ($tag === 'ko' || str_starts_with($tag, 'ko-')) {
                return 'KR';
            }
        }

        return null;
    }
}
