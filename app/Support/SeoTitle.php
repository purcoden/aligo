<?php

namespace App\Support;

/**
 * Nama produk untuk <title>, og:title, meta description, dan JSON-LD halaman
 * produk. Murni tampilan: tidak membaca/menulis nama provider, label katalog,
 * slug, SKU, harga, atau status. Aturan dan alasan: config/seo_titles.php.
 */
class SeoTitle
{
    /**
     * @param  array<string, string>|null  $exact  default: config('seo_titles.exact')
     * @param  array<string, string>|null  $abbr   default: config('seo_titles.abbr')
     */
    public static function name(?string $providerName, ?string $label, bool $isGame, ?array $exact = null, ?array $abbr = null): string
    {
        $exact ??= (array) config('seo_titles.exact', []);

        $key = SearchKeywords::normalize($providerName);
        if ($key !== '' && isset($exact[$key])) {
            return $exact[$key];
        }

        $text = self::clean($label !== null && trim($label) !== '' ? $label : (string) $providerName);
        if ($text === '') {
            return '';
        }
        $text = self::withAbbreviation($text, $abbr ?? (array) config('seo_titles.abbr', []));

        // Kata kerja mengikuti jenis produk; tidak diulang bila nama sudah memuatnya.
        $verb = preg_match('/^(top ?up|beli|voucher)/i', $text) ? '' : ($isGame ? 'Top Up ' : 'Beli ');

        return $verb . $text;
    }

    /** "Free Fire Max Global" -> "Free Fire Max Global (FF Max)"; merek dicocokkan sebagai kata utuh di awal. */
    private static function withAbbreviation(string $text, array $abbrs): string
    {
        $norm = ' ' . SearchKeywords::normalize($text) . ' ';
        uksort($abbrs, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($abbrs as $brand => $abbr) {
            if (str_starts_with($norm, ' ' . $brand . ' ')) {
                return str_contains($norm, ' ' . SearchKeywords::normalize($abbr) . ' ') ? $text : $text . ' (' . $abbr . ')';
            }
        }

        return $text;
    }

    /** Potong di batas kata (bukan di tengah kata) agar <title> tidak berakhir "Pembeli". */
    public static function limit(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,(&-");
    }

    /** Rapikan label provider: spasi, HURUF KAPITAL SEMUA, dan klaim harga "murah". */
    public static function clean(string $label): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        $text = trim(preg_replace('/\b(termurah|murah)\b/iu', '', $text) ?? '');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if ($text !== '' && $text === mb_strtoupper($text) && preg_match('/\p{Lu}/u', $text)) {
            $text = implode(' ', array_map(
                fn (string $word) => mb_strlen(preg_replace('/[^\p{L}]/u', '', $word)) <= 3
                    ? $word
                    : mb_convert_case($word, MB_CASE_TITLE),
                explode(' ', $text)
            ));
        }

        return $text;
    }
}
