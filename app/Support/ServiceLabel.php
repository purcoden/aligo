<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normalisasi nama/keterangan layanan untuk TAMPILAN.
 *
 * Provider VIPayment menempelkan emoji marketing pada nama layanan yang
 * disimpan apa adanya oleh App\Services\Vipayment\ServiceCatalogSync
 * (mis. "Facebook Followers [Speed: 40K/D] ⛔️💧", "... [ Love ❤️ ] ..."):
 *
 *   - emoji yang punya makna badge (⚡ 🔥 ⭐ 💧 ♻ ⛔ 🚀 …) diganti ikon SVG
 *     dari config('storefront.icons') lewat token di config('storefront.service_badges');
 *   - emoji lain (reaksi Love/Angry/Haha, bendera negara, 💩) hanya dibuang —
 *     maknanya sudah tertulis di teks nama itu sendiri;
 *   - tidak ada emoji yang lolos ke layar.
 *
 * SEMUA pemrosesan di sini bersifat display-only. Kolom `vip_services.name`
 * dan snapshot `vip_transactions.service_name` di database TIDAK diubah —
 * sync provider akan menimpanya lagi dan data mentah tetap berguna untuk
 * debugging. Dipakai bersama oleh storefront (payload JSON + SVG), Blade
 * (<x-service-name>), email (teks polos), dan panel admin.
 */
class ServiceLabel
{
    public const MLBB_WEEKLY_PASS_ICON   = 'mlbb-weekly-diamond-pass-icon.webp';
    public const MLBB_TWILIGHT_PASS_ICON = 'mlbb-twilight-pass-icon.png';

    /**
     * Blok emoji / pictograph yang dibuang dari teks tampilan:
     * seluruh emoji SMP (termasuk bendera 1F1E6–1F1FF), Miscellaneous Symbols
     * + Dingbats (2600–27BF, mencakup ⚡ ⛔ ♻ ✅ ❤ ❌ ✨), simbol lain-lain
     * (2B00–2BFF → ⭐), Misc Technical (2300–23FF → ⏰ ⌛), variation selector,
     * ZWJ, dan keycap. Panah teks biasa (→ U+2192), tanda kutip tipografi,
     * en/em-dash, dan bullet TIDAK termasuk — hanya karakter di bawah 2000
     * atau di luar rentang ini yang aman dari penghapusan.
     */
    private const EMOJI_PATTERN =
        '/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2300}-\x{23FF}'
        . '\x{FE00}-\x{FE0F}\x{200D}\x{20E3}\x{2049}\x{203C}\x{2122}\x{2139}]/u';

    /**
     * Pisahkan satu string mentah menjadi teks bersih + daftar token ikon.
     *
     * @return array{clean: string, badges: array<int, string>}
     */
    public static function parse(?string $raw): array
    {
        $raw = (string) $raw;

        if (trim($raw) === '') {
            return ['clean' => '', 'badges' => []];
        }

        return ['clean' => self::clean($raw), 'badges' => self::badges($raw)];
    }

    /** Teks layanan tanpa emoji apa pun, dirapikan. */
    public static function clean(?string $raw): string
    {
        $raw = (string) $raw;

        if ($raw === '') {
            return '';
        }

        $out = preg_replace(self::EMOJI_PATTERN, '', $raw) ?? $raw;

        // Rapikan sisa: kurung yang jadi kosong ("[ Angry 😡 ]" -> "[ Angry ]"),
        // spasi ganda, lalu pemisah menggantung di ujung.
        $out = preg_replace('/[\(\[\{]\s*[\)\]\}]/u', '', $out) ?? $out;
        $out = preg_replace('/\s+/u', ' ', $out) ?? $out;
        $out = preg_replace('/^[\s\-\x{2013}\x{2014}\x{2022}\x{00B7}|\/]+|[\s\-\x{2013}\x{2014}\x{2022}\x{00B7}|\/]+$/u', '', $out) ?? $out;
        $out = trim($out);

        return $out === '' ? trim($raw) : $out;
    }

    /**
     * Token ikon (nama di config('storefront.icons')) untuk emoji badge yang
     * muncul di string. Unik, urut kemunculan di peta, maksimal 4.
     *
     * @return array<int, string>
     */
    public static function badges(?string $raw): array
    {
        $raw = (string) $raw;

        if ($raw === '') {
            return [];
        }

        $tokens = [];

        foreach ((array) config('storefront.service_badges', []) as $emoji => $token) {
            if ($emoji !== '' && $token !== '' && mb_strpos($raw, (string) $emoji) !== false
                && !in_array($token, $tokens, true)) {
                $tokens[] = $token;
            }
        }

        return array_slice($tokens, 0, 4);
    }

    /**
     * Ikon khusus Weekly Diamond Pass / Twilight Pass — HANYA untuk kategori
     * Mobile Legends (nama kategori + nama item harus cocok dua-duanya).
     * Game lain yang kebetulan punya item bernama sama tidak dapat ikon ini.
     * "Mobile Legends: Adventure" dan game lain berawalan serupa sengaja tidak
     * cocok. Mengembalikan nama file di /assets/images/general/, atau null.
     */
    public static function mlbbPassIcon(?string $categoryName, ?string $itemName): ?string
    {
        $category = mb_strtolower(trim((string) $categoryName));
        $isMlbb = preg_match(
            '/^mobile legends(?: [ab]| gift| vilog| \((?:global|malaysia|philippines|brazil|russia|singapore|turkey)\))?$/u',
            $category
        ) === 1;

        if (! $isMlbb) {
            return null;
        }

        return match (true) {
            preg_match('/weekly\s*diamond\s*pass/i', (string) $itemName) === 1 => self::MLBB_WEEKLY_PASS_ICON,
            preg_match('/twilight\s*pass/i', (string) $itemName) === 1          => self::MLBB_TWILIGHT_PASS_ICON,
            default => null,
        };
    }

    /**
     * Apakah nominal ini produk diamond — diputuskan dari nama item itu
     * sendiri ("Diamond", "Diamonds", salah ketik "Diamondss", atau emoji 💎
     * dari provider), TIDAK pernah dari nama item lain di kategorinya. Data
     * kita tidak punya kolom mata uang per kategori, dan menebak dari
     * proporsi nama item memberi ikon ke produk non-diamond (Kafra Card,
     * Twilight Pass, Starter Pack di kategori yang mayoritas diamond).
     * Batas kata hanya di depan supaya salah ketik data provider tetap kena.
     */
    public static function mentionsDiamond(?string $raw): bool
    {
        return preg_match('/\bdiamonds?|\x{1F48E}/iu', (string) $raw) === 1;
    }

    /**
     * Baris <svg> badge untuk konteks yang tidak bisa memakai <x-ag-icon>,
     * yaitu payload JSON yang dibaca purchase-panel.js. Aman disuntik apa
     * adanya: markup hanya dibangun dari config('storefront.icons') lewat
     * token peta yang tetap — tidak pernah dari string milik provider.
     */
    public static function badgesHtml(?string $raw, string $class = 'pp-nominal-btn__badge'): string
    {
        $icons = (array) config('storefront.icons', []);
        $html  = '';

        foreach (self::badges($raw) as $token) {
            $d = $icons[$token] ?? null;

            if ($d === null) {
                continue;
            }

            $html .= '<svg class="' . e($class) . '" data-badge="' . e($token) . '" '
                . 'viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
                . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
        }

        return $html;
    }

    /**
     * Versi ringkas untuk teks berjalan (ticker, subject e-mail):
     * bersih + dipangkas.
     */
    public static function short(?string $raw, int $limit = 48): string
    {
        return Str::limit(self::clean($raw), $limit);
    }

    /**
     * Rapikan format nama nominal bonus untuk kartu storefront saja:
     * "28 Diamonds (25 + 3 Bonus)" -> "28 (25+3) Diamonds" (gaya Bangjeff).
     *
     * HANYA dipakai di StorefrontController::nominalItem() — bukan pengganti
     * clean(). Nama asli (hasil clean() biasa) tetap dipakai di admin, email,
     * invoice, dan riwayat transaksi, karena teks itu adalah catatan/bukti
     * transaksi, bukan tampilan marketing.
     *
     * Nama yang tidak cocok pola "<total> <label> (<a> + <b> Bonus)" (mis.
     * Weekly Pass, item tanpa bonus) dikembalikan apa adanya lewat clean().
     */
    public static function formatNominalName(?string $raw): string
    {
        $clean = self::clean($raw);

        $pattern = '/^([\d.,]+)\s+(.+?)\s*\(\s*([\d.,]+)\s*\+\s*([\d.,]+)\s*Bonus\s*\)$/iu';

        if (!preg_match($pattern, $clean, $m)) {
            return $clean;
        }

        [, $total, $label, $a, $b] = $m;

        return "{$total} ({$a}+{$b}) " . trim($label);
    }
}
