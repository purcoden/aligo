<?php

namespace App\Support;

/**
 * Alias pencarian per kategori katalog (config/search_keywords.php).
 *
 * Hanya menghasilkan teks pencarian; tidak membaca/menulis harga, SKU,
 * provider, maupun alur transaksi.
 */
class SearchKeywords
{
    /** Batas per kategori supaya payload indeks tetap kecil (ratusan kategori). */
    private const MAX_PER_CATEGORY = 40;

    /** Huruf kecil, tanda baca -> spasi, spasi rapat. "By.U" -> "by u". */
    public static function normalize(?string $text): string
    {
        $text = mb_strtolower((string) $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * @param  array<int, string|null>  $names  nama/label kategori
     * @param  array<int, array<string, mixed>>|null  $rules  default: config
     * @return array<int, string> alias unik, sudah dinormalkan, tanpa kata yang sudah ada di nama
     */
    public static function for(array $names, ?array $rules = null): array
    {
        $rules ??= (array) config('search_keywords', []);

        $haystack = ' ' . self::normalize(implode(' ', array_filter($names))) . ' ';
        if (trim($haystack) === '') {
            return [];
        }

        $out = [];
        foreach ($rules as $rule) {
            if (self::contains($haystack, (array) ($rule['exclude'] ?? []))) {
                continue;
            }
            if (! self::contains($haystack, (array) ($rule['match'] ?? []))) {
                continue;
            }
            foreach ((array) ($rule['keywords'] ?? []) as $keyword) {
                $keyword = self::normalize($keyword);
                if ($keyword !== '') {
                    $out[$keyword] = true;
                }
            }
        }

        // Kata yang sudah ada di nama tidak perlu diulang di indeks.
        $keywords = array_values(array_filter(
            array_keys($out),
            fn (string $keyword) => ! str_contains($haystack, ' ' . $keyword . ' ')
        ));

        return array_slice($keywords, 0, self::MAX_PER_CATEGORY);
    }

    /** @param array<int, string> $phrases */
    private static function contains(string $haystack, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            $phrase = self::normalize($phrase);
            if ($phrase !== '' && str_contains($haystack, ' ' . $phrase . ' ')) {
                return true;
            }
        }

        return false;
    }
}
