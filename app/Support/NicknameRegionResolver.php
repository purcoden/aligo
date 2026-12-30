<?php

namespace App\Support;

/**
 * Normalisasi dan validasi metadata region/negara dari respons API cek username.
 *
 * Prinsip ketat:
 * - HANYA menerima data region/negara yang benar-benar dikembalikan oleh provider.
 * - TIDAK PERNAH menebak dari nama kategori/produk atau fallback default ke Indonesia.
 * - Jika data kosong, tidak valid, atau tidak dikenal, kembalikan null agar UI hanya
 *   menampilkan nama player tanpa bendera.
 */
class NicknameRegionResolver
{
    /**
     * Peta kode negara ISO 3166-1 alpha-2 yang didukung UI bendera lingkaran beserta
     * nama tampilan standar untuk tooltip / accessibility label.
     *
     * @var array<string, string>
     */
    private const COUNTRIES = [
        'ID' => 'Indonesia',
        'MY' => 'Malaysia',
        'SG' => 'Singapore',
        'TH' => 'Thailand',
        'JP' => 'Japan',
        'KR' => 'South Korea',
        'PH' => 'Philippines',
        'VN' => 'Vietnam',
        'CN' => 'China',
        'TW' => 'Taiwan',
        'HK' => 'Hong Kong',
        'BR' => 'Brazil',
        'RU' => 'Russia',
        'TR' => 'Turkey',
        'US' => 'United States',
        'GB' => 'United Kingdom',
        'AU' => 'Australia',
        'IN' => 'India',
        'DE' => 'Germany',
        'FR' => 'France',
        'CA' => 'Canada',
        'MX' => 'Mexico',
        'SA' => 'Saudi Arabia',
        'AE' => 'United Arab Emirates',
        'MM' => 'Myanmar',
        'KH' => 'Cambodia',
        'LA' => 'Laos',
        'BN' => 'Brunei',
    ];

    /**
     * Alias nama negara (Inggris / Indonesia / singkatan umum provider) -> ISO alpha-2.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'indonesia'            => 'ID',
        'malaysia'             => 'MY',
        'singapore'            => 'SG',
        'singapura'            => 'SG',
        'thailand'             => 'TH',
        'japan'                => 'JP',
        'jepang'               => 'JP',
        'south korea'          => 'KR',
        'korea selatan'        => 'KR',
        'republic of korea'    => 'KR',
        'korea'                => 'KR',
        'philippines'          => 'PH',
        'filipina'             => 'PH',
        'vietnam'              => 'VN',
        'viet nam'             => 'VN',
        'china'                => 'CN',
        'tiongkok'             => 'CN',
        'taiwan'               => 'TW',
        'hong kong'            => 'HK',
        'hongkong'             => 'HK',
        'brazil'               => 'BR',
        'brasil'               => 'BR',
        'russia'               => 'RU',
        'rusia'                => 'RU',
        'russian federation'   => 'RU',
        'turkey'               => 'TR',
        'turki'                => 'TR',
        'turkiye'              => 'TR',
        'united states'        => 'US',
        'united states of america' => 'US',
        'usa'                  => 'US',
        'amerika serikat'      => 'US',
        'united kingdom'       => 'GB',
        'uk'                   => 'GB',
        'inggris'              => 'GB',
        'australia'            => 'AU',
        'india'                => 'IN',
        'germany'              => 'DE',
        'jerman'               => 'DE',
        'france'               => 'FR',
        'prancis'              => 'FR',
        'canada'               => 'CA',
        'kanada'               => 'CA',
        'mexico'               => 'MX',
        'meksiko'              => 'MX',
        'saudi arabia'         => 'SA',
        'arab saudi'           => 'SA',
        'united arab emirates' => 'AE',
        'uae'                  => 'AE',
        'myanmar'              => 'MM',
        'cambodia'             => 'KH',
        'kamboja'              => 'KH',
        'laos'                 => 'LA',
        'brunei'               => 'BN',
        'brunei darussalam'    => 'BN',
    ];

    /**
     * Resolusi nilai region/negara mentah (string atau array dari respons provider)
     * menjadi pasangan tervalidasi `['code' => 'ID', 'name' => 'Indonesia']`, atau null.
     *
     * @param  mixed  $raw
     * @return array{code: string, name: string}|null
     */
    public static function resolve(mixed $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        if (is_array($raw)) {
            foreach (['code', 'iso', 'iso2', 'country_code', 'name', 'label', 'country'] as $key) {
                if (isset($raw[$key]) && is_string($raw[$key])) {
                    $resolved = self::resolveString($raw[$key]);
                    if ($resolved !== null) {
                        return $resolved;
                    }
                }
            }

            return null;
        }

        if (is_string($raw)) {
            return self::resolveString($raw);
        }

        return null;
    }

    /**
     * @return array{code: string, name: string}|null
     */
    private static function resolveString(string $value): ?array
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $upper = strtoupper($trimmed);
        if (isset(self::COUNTRIES[$upper])) {
            return [
                'code' => $upper,
                'name' => self::COUNTRIES[$upper],
            ];
        }

        $normalized = mb_strtolower($trimmed);
        $normalized = preg_replace('/[^a-z\s]+/u', ' ', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        if ($normalized !== '' && isset(self::ALIASES[$normalized])) {
            $code = self::ALIASES[$normalized];

            return [
                'code' => $code,
                'name' => self::COUNTRIES[$code],
            ];
        }

        return null;
    }
}
