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
    public const MLBB_FIRST_TOPUP_ICON   = 'mlbb-first-topup-icon.webp';
    public const MCGG_WEEKLY_CARD_ICON   = 'mcgg-weekly-card-icon.webp?v=2';
    public const MCGG_FIRST_TOPUP_ICON   = 'mcgg-first-topup-icon.webp';
    public const MLBB_TWILIGHT_PASS_ICON = 'mlbb-twilight-pass-icon.webp';
    public const MLBB_WEEKLY_ELITE_ICON  = 'mlbb-weekly-elite-bundle-icon.webp';
    public const MLBB_MONTHLY_EPIC_ICON  = 'mlbb-monthly-epic-bundle-icon.webp';
    public const MLBB_MONTHLY_ELITE_ICON = self::MLBB_MONTHLY_EPIC_ICON;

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
     * Ikon khusus Weekly Diamond Pass / Twilight Pass / Weekly Elite / Monthly Epic — HANYA untuk kategori
     * Mobile Legends (nama kategori + nama item harus cocok dua-duanya).
     * Game lain yang kebetulan punya item bernama sama tidak dapat ikon ini.
     * "Mobile Legends: Adventure" dan game lain berawalan serupa sengaja tidak
     * cocok. Mengembalikan nama file di /assets/images/general/, atau null.
     */
    public static function mlbbPassIcon(?string $categoryName, ?string $itemName): ?string
    {
        $category = mb_strtolower(trim((string) $categoryName));
        $item = (string) $itemName;

        if (str_starts_with($category, 'magic chess')) {
            if (preg_match('/\bweekly\s+card\b/i', $item) === 1) {
                return self::MCGG_WEEKLY_CARD_ICON;
            }
            if (preg_match('/first\s*(?:top\s*up|recharge)|double\s*diamond|top\s*up\s*pertama/i', $item) === 1) {
                return self::MCGG_FIRST_TOPUP_ICON;
            }

            return null;
        }

        $isMlbb = preg_match(
            '/^mobile legends(?: [ab]| gift| vilog| \((?:global|malaysia|philippines|brazil|russia|singapore|turkey)\))?$/u',
            $category
        ) === 1;

        if (! $isMlbb) {
            return null;
        }

        return match (true) {
            self::isMlbbWeeklyPass($item)                                                     => self::MLBB_WEEKLY_PASS_ICON,
            preg_match('/first\s*top\s*up|double\s*diamond|top\s*up\s*pertama/i', $item) === 1 => self::MLBB_FIRST_TOPUP_ICON,
            preg_match('/twilight\s*pass/i', $item) === 1                                     => self::MLBB_TWILIGHT_PASS_ICON,
            preg_match('/\bweekly\s+elite\s+(?:bundle|pack)\b/i', $item) === 1                => self::MLBB_WEEKLY_ELITE_ICON,
            preg_match('/\bmonthly\s+epic\s+(?:bundle|pack)\b/i', $item) === 1                => self::MLBB_MONTHLY_EPIC_ICON,
            // Keputusan produk: Monthly Elite memakai ikon yang sama dengan Monthly Epic
            // (belum ada aset resmi khusus Monthly Elite). Sengaja cabang terpisah agar
            // mudah diganti bila aset Monthly Elite tersedia.
            preg_match('/\bmonthly\s+elite\s+(?:bundle|pack)\b/i', $item) === 1               => self::MLBB_MONTHLY_ELITE_ICON,
            default => null,
        };
    }

    /**
     * Weekly Diamond Pass menurut penamaan provider yang benar-benar ada di
     * katalog MLBB: "Weekly Diamond Pass", "Weekly Diamonds Pass" (pakai "s",
     * mis. MLVILOGWDP-S22 / MLSGWDP-S13), dan "Weekly Pass" polos, termasuk
     * "Mobile Legends - Weekly Pass (#4690783)". ID 4690783 sama dengan yang
     * dipakai ML4690783-S7 ("1x Weekly Diamond Pass"), jadi "Weekly Pass"
     * memang produk yang sama. Bentuk polos itu sengaja di-anchor penuh agar
     * "Weekly Elite Bundle", "Weekly Tested Services", dsb. tidak ikut.
     */
    private static function isMlbbWeeklyPass(string $itemName): bool
    {
        return preg_match('/weekly\s*diamonds?\s*pass/i', $itemName) === 1
            || preg_match('/^(?:mobile legends\s*-\s*)?weekly pass(?:\s*\(#\d+\))?$/i', trim($itemName)) === 1;
    }

    /**
     * Apakah kategori ini menampilkan badge "⚡ Pengiriman Instan" pada kartu
     * nominalnya. Berlaku untuk game/topup/prepaid/voucher/streaming, selama
     * diaktifkan lewat config('storefront.instant_label.enabled'). Sosial
     * media (kind=social) tidak berlabel — proses dropnya manual/bertahap,
     * bukan pengiriman langsung. Pengecualian per-nominal lain (sold out,
     * joki, via-login) ditentukan di StorefrontController::nominalItem()
     * karena sifatnya per-SKU, bukan per-kategori. Murni presentation label.
     */
    public static function showsInstantLabel(\App\Models\ServiceCategory $category): bool
    {
        return (bool) (config('storefront.instant_label.enabled') ?? false)
            && $category->kind !== \App\Models\VipService::KIND_SOCIAL;
    }

    /**
     * Keputusan per-SKU badge "Pengiriman Instan" (satu sumber untuk kartu nominal
     * halaman produk): kategori mengizinkan
     * ($categoryAllows = showsInstantLabel()), nominal tidak habis, bukan joki, dan
     * bukan via-login (deteksi sama dengan FulfillmentMapping::resolve()).
     */
    public static function instantEligible(bool $categoryAllows, \App\Models\VipService $service): bool
    {
        return $categoryAllows
            && !$service->is_sold_out
            && !(bool) data_get($service->meta, 'joki', false)
            && preg_match('/VILOG/i', (string) $service->code) !== 1;
    }

    /**
     * Heuristik lama (nama/keterangan) untuk label "Pengiriman Instan"; tidak
     * lagi dipakai storefront, dipertahankan bila ingin kembali konservatif.
     *
     * Data katalog tidak punya penanda "instan", jadi ini sengaja konservatif —
     * label palsu lebih buruk daripada label yang hilang. Bukan instan bila:
     *  - joki (dikerjakan orang), atau
     *  - nama menyebut SLOW / SEMI FAST / PO / pre-order / estimasi / antrian /
     *    manual / 1x24 jam, atau
     *  - keterangan provider yang sudah disaring (accountNotice) menyebut
     *    proses manual, "tidak instan", estimasi, atau jam layanan terbatas.
     * Catatan umum seperti "jika pesanan tertahan, hubungi admin" tidak
     * menggugurkan label.
     */
    public static function isInstantDelivery(?string $name, ?string $notice, bool $joki = false): bool
    {
        if ($joki) {
            return false;
        }

        if (preg_match('/\b(?:slow|semi[\s-]?fast|pre[\s-]?order|po|estimasi|antri(?:an)?|antrean|manual)\b|\b1\s*x\s*24\b|24\s*jam/iu', (string) $name) === 1) {
            return false;
        }

        return preg_match('/manual|tidak instan|estimasi|jam layanan/iu', (string) $notice) !== 1;
    }

    /**
     * Satu <svg> dari config('storefront.icons') untuk payload JSON
     * purchase-panel.js (markup hanya dari peta ikon tetap milik ALIGO).
     * String kosong bila token tidak dikenal.
     */
    public static function iconHtml(string $token, string $class = ''): string
    {
        $d = ((array) config('storefront.icons', []))[$token] ?? null;

        if ($d === null) {
            return '';
        }

        return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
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
     * Alias nama game dari provider yang sering muncul sebagai prefix nama SKU
     * namun berbeda ejaan dengan nama kategori game ALIGO.
     * Hanya dipakai untuk kategori bertipe `game`.
     *
     * @var array<string, array<int, string>>
     */
    private const GAME_PREFIX_ALIASES = [
        'arena of valor'               => ['AOV'],
        'delta force garena'           => ['Delta Force'],
        'delta force indonesia'        => ['Delta Force'],
        'magic chess'                  => ['Magic Chess Go Go', 'MCGG'],
        'league of legends pc'         => ['League of Legends'],
        'whiteout survival frost star' => ['Whiteout Survival'],
    ];

    /**
     * Bersihkan embel-embel negara & label "Global" untuk lapisan tampilan
     * katalog internasional saja (display-only; DB tidak diubah).
     *
     * Contoh:
     *   - "Mobile Legends (Malaysia)" -> "Mobile Legends"
     *   - "Free Fire (Singapore)"     -> "Free Fire"
     *   - "PUBG Mobile Global"        -> "PUBG Mobile"
     *   - "Delta Force Garena (Malaysia)" -> "Delta Force Garena"
     *   - "19 (18+1) Delta Coins - Garena (MY)" -> "19 (18+1) Delta Coins - Garena"
     */
    public static function cleanInternationalDisplayName(?string $raw, bool $isInternational = true): string
    {
        $clean = self::clean($raw);
        if ($clean === '' || ! $isInternational) {
            return $clean;
        }

        $out = $clean;

        // 1. Hapus penanda negara/region dalam tanda kurung: (Malaysia), (MY), (Singapore), (SG),
        //    (Thailand), (TH), (Japan), (JP), (South Korea), (Korea), (KR), (Global), dll.
        $parenPattern = '/\s*\(\s*(?:global|malaysia|my|singapore|singapura|sg|thailand|th|japan|jepang|jp|south\s+korea|korea\s+selatan|korea|kr|china|tiongkok|cn|indonesia|id)\s*\)/iu';
        $out = preg_replace($parenPattern, '', $out) ?? $out;

        // 2. Hapus kata "Global" atau nama negara yang menempel sebagai embel-embel
        //    di awal/tengah/akhir (bukan bagian dari nominal/edisi/brand).
        $tokenPattern = '/(?:\s*[\-\x{2013}\x{2014}|\/]\s*|\s+)\b(?:global|malaysia|singapore|singapura|thailand|japan|jepang|south\s+korea|korea\s+selatan|korea)\b/iu';
        $candidate = preg_replace($tokenPattern, '', $out);
        if (is_string($candidate) && trim($candidate) !== '') {
            $out = $candidate;
        }

        $leadingToken = '/^(?:global|malaysia|singapore|singapura|thailand|japan|jepang|south\s+korea|korea\s+selatan|korea)(?:\s*[\-\x{2013}\x{2014}:|\/]\s*|\s+)/iu';
        $candidate2 = preg_replace($leadingToken, '', $out);
        if (is_string($candidate2) && mb_strlen(trim($candidate2)) >= 2) {
            $out = $candidate2;
        }

        $out = preg_replace('/\s+/u', ' ', $out) ?? $out;
        $out = preg_replace('/^[\s\-\x{2013}\x{2014}\x{2022}\x{00B7}|\/]+|[\s\-\x{2013}\x{2014}\x{2022}\x{00B7}|\/]+$/u', '', $out) ?? $out;
        $out = trim($out);

        return $out === '' ? $clean : $out;
    }

    /**
     * Bersihkan embel-embel nama negara & kata "Global" dari nama nominal produk
     * pada tampilan halaman H2H (display-only; nama DB & kode SKU tidak diubah).
     *
     * Contoh:
     *   - "PUBG Mobile Global 60 UC"                       -> "PUBG Mobile 60 UC"
     *   - "Free Fire Malaysia 25 Diamond"                  -> "Free Fire 25 Diamond"
     *   - "Free Fire Singapura Weekly Membership"          -> "Free Fire Weekly Membership"
     *   - "Mobile Legends Weekly Diamond Pass (Indonesia)" -> "Mobile Legends Weekly Diamond Pass"
     *   - "Delta Force - 19 (18+1) Delta Coins - Garena (MY)" -> "Delta Force - 19 (18+1) Delta Coins - Garena"
     *   - "Honkai Impact 3 65 Crystals (ID)"               -> "Honkai Impact 3 65 Crystals"
     */
    public static function cleanH2hNominalName(?string $raw): string
    {
        $clean = self::clean($raw);
        if ($clean === '') {
            return '';
        }

        $out = $clean;

        // 1. Hapus penanda negara/region/Global dalam tanda kurung (...) atau [...]
        $bracketPattern = '/\s*[\(\[]\s*(?:global|malaysia|my|singapore|singapura|sg|thailand|th|japan|jepang|jp|south\s+korea|korea\s+selatan|korea|kr|china|tiongkok|cn|indonesia|id)\s*[\)\]]/iu';
        $out = preg_replace($bracketPattern, '', $out) ?? $out;

        // 2. Hapus kode negara 2 huruf di akhir setelah pemisah eksplisit (-, –, —, |, /)
        $trailingCodePattern = '/\s*[\-\x{2013}\x{2014}|\/]\s*(?:my|sg|th|jp|kr|cn|id)\s*$/iu';
        $candidate = preg_replace($trailingCodePattern, '', $out);
        if (is_string($candidate) && trim($candidate) !== '') {
            $out = $candidate;
        }

        // 3. Hapus kata "Global" atau nama negara penuh di tengah/akhir/awal
        $countryWords = 'global|malaysia|singapore|singapura|thailand|japan|jepang|south\s+korea|korea\s+selatan|korea|indonesia';
        $midOrEndPattern = '/(?:\s*[\-\x{2013}\x{2014}|\/]\s*|\s+)\b(?:' . $countryWords . ')\b/iu';
        $candidate2 = preg_replace($midOrEndPattern, '', $out);
        if (is_string($candidate2) && trim($candidate2) !== '') {
            $out = $candidate2;
        }

        $leadingPattern = '/^(?:' . $countryWords . ')(?:\s*[\-\x{2013}\x{2014}:|\/]\s*|\s+)/iu';
        $candidate3 = preg_replace($leadingPattern, '', $out);
        if (is_string($candidate3) && mb_strlen(trim($candidate3)) >= 2) {
            $out = $candidate3;
        }

        $out = preg_replace('/\s+/u', ' ', $out) ?? $out;
        $out = preg_replace('/^[\s\-\x{2013}\x{2014}\x{2022}\x{00B7}|\/]+|[\s\-\x{2013}\x{2014}\x{2022}\x{00B7}|\/]+$/u', '', $out) ?? $out;
        $out = trim($out);

        return $out === '' ? $clean : $out;
    }

    /**
     * Format nama tampilan kategori/produk internasional:
     *   - Bersihkan embel-embel negara panjang & "Global".
     *   - Tambahkan kode ISO 2 huruf uppercase dari country mapping resmi (MY/SG/TH/JP/KR).
     *   - Pastikan tidak pernah menduplikasi suffix bila sudah berakhiran kode yang sama.
     *   - Untuk Indonesia (null/kosong/'ID'): kembalikan nama asli tanpa kode negara.
     */
    public static function formatInternationalCategoryName(?string $raw, ?string $countryCode): string
    {
        $code = strtoupper(trim((string) ($countryCode ?? '')));
        if ($code === '' || $code === \App\Models\VipService::SCOPE_ID) {
            return self::clean($raw);
        }

        $clean = self::cleanInternationalDisplayName($raw, true);
        if ($clean === '') {
            return $code;
        }

        // Hindari duplikasi jika nama sudah memiliki suffix kode negara yang sama (mis. "Mobile Legends MY")
        if (preg_match('/\s+' . preg_quote($code, '/') . '$/iu', $clean) === 1) {
            return preg_replace('/\s+' . preg_quote($code, '/') . '$/iu', ' ' . $code, $clean) ?? $clean;
        }

        return "{$clean} {$code}";
    }

    /**
     * Rapikan nama nominal untuk kartu produk storefront saja (display-only):
     * - KHUSUS kategori `game`: menghilangkan pengulangan nama game di awal
     *   judul jika sudah jelas dari konteks kategori, serta menghapus label
     *   region redundan `(Indonesia)` di akhir judul (region non-Indonesia
     *   seperti `(Brazil)` tetap dipertahankan).
     * - Kategori non-game (Internet & Pulsa, E-Wallet, Voucher & Layanan):
     *   nama produk asli dipertahankan utuh agar operator, provider, jenis
     *   voucher, dan identitas produk tidak hilang.
     * - Merapikan pola bonus ("28 Diamonds (25 + 3 Bonus)" -> "28 (25+3) Diamonds").
     * - Seluruh detail First Top Up (mis. "100 (50+50) Diamonds - First Top Up")
     *   tetap utuh.
     *
     * HANYA dipakai di StorefrontController::nominalItem() — bukan pengganti
     * clean(). Nama asli di database, admin, email, invoice, dan riwayat
     * transaksi tetap utuh.
     */
    public static function formatNominalName(?string $raw, ?string $categoryName = null, ?string $categoryKind = null, ?string $countryCode = null): string
    {
        $clean = self::clean($raw);

        if ($clean === '') {
            return '';
        }

        $out = $clean;
        $isIntl = $countryCode !== null && trim($countryCode) !== '' && strtoupper(trim($countryCode)) !== \App\Models\VipService::SCOPE_ID;

        if ($categoryKind === \App\Models\VipService::KIND_GAME && $categoryName !== null && trim($categoryName) !== '') {
            $effectiveCategoryName = $isIntl
                ? self::cleanInternationalDisplayName($categoryName, true)
                : $categoryName;

            $out = self::stripRedundantGamePrefix($out, $effectiveCategoryName);

            if ($isIntl) {
                $out = self::cleanInternationalDisplayName($out, true);
            } else {
                // Hapus penanda "(Indonesia)" yang redundan di akhir judul kartu game Indonesia.
                $withoutIndonesia = preg_replace('/\s*\(\s*indonesia\s*\)\s*$/iu', '', $out);
                if (is_string($withoutIndonesia) && trim($withoutIndonesia) !== '') {
                    $out = trim($withoutIndonesia);
                }
            }

            // Provider Digiflazz menamai SKU First Top Up (Double Diamonds) sebagai
            // "First Top Up 50+Bonus Diamonds" (total = 2x base). Tampilkan format
            // lengkap agar total diamond & rincian bonus (50+50) jelas di kartu produk.
            if (preg_match('/^first\s+top\s+up\s+(\d+)\s*\+\s*bonus\s+diamonds?$/iu', $out, $ftu) === 1) {
                $base = (int) $ftu[1];
                $total = $base * 2;

                return "{$total} ({$base}+{$base}) Diamonds - First Top Up";
            }

            // Magic Chess: Go Go menamai SKU First Top Up sebagai
            // "Magic Chess Go Go First Recharge 50+50 Diamonds".
            if (preg_match('/^(?:go\s+go\s+)?first\s+recharge\s+(\d+)\s*\+\s*(\d+)\s+diamonds?$/iu', $out, $fr) === 1) {
                $base = (int) $fr[1];
                $bonus = (int) $fr[2];
                $total = $base + $bonus;

                return "{$total} ({$base}+{$bonus}) Diamonds – First Top Up";
            }

            // Rapikan sisa prefix "Go Go " pada judul kartu Magic Chess: Go Go.
            if (str_starts_with(mb_strtolower(trim($categoryName)), 'magic chess')) {
                $withoutGoGo = preg_replace('/^go\s+go\s+/iu', '', $out);
                if (is_string($withoutGoGo) && trim($withoutGoGo) !== '') {
                    $out = trim($withoutGoGo);
                }
            }
        }

        $out = preg_replace('/\s+/u', ' ', trim($out)) ?? trim($out);

        if ($out === '') {
            $out = $clean;
        }

        $pattern = '/^([\d.,]+)\s+(.+?)\s*\(\s*([\d.,]+)\s*\+\s*([\d.,]+)\s*Bonus\s*\)$/iu';

        if (!preg_match($pattern, $out, $m)) {
            return $out;
        }

        [, $total, $label, $a, $b] = $m;

        return "{$total} ({$a}+{$b}) " . trim($label);
    }

    /**
     * Hapus prefix nama game yang berulang di awal judul kartu game secara
     * kontekstual. Tidak menghapus jika sisa teks menjadi terlalu pendek/kosong.
     */
    private static function stripRedundantGamePrefix(string $title, string $categoryName): string
    {
        $catClean = trim(preg_replace('/\s+/u', ' ', $categoryName) ?? $categoryName);
        $catLower = mb_strtolower($catClean);

        $candidates = [$catClean];

        if (isset(self::GAME_PREFIX_ALIASES[$catLower])) {
            foreach (self::GAME_PREFIX_ALIASES[$catLower] as $alias) {
                $candidates[] = $alias;
            }
        }

        // Urutkan dari terpanjang agar "Free Fire Max" dicocokkan sebelum "Free Fire".
        $candidates = array_values(array_unique($candidates));
        usort($candidates, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($candidates as $prefix) {
            if (mb_strlen($prefix) < 2) {
                continue;
            }

            $quoted = preg_quote($prefix, '/');
            $regex = '/^' . $quoted . '(?:\s*[\-\x{2013}\x{2014}:|\/]\s*|\s+)(.+)$/iu';

            if (preg_match($regex, $title, $m) === 1) {
                $rest = trim($m[1]);
                if (mb_strlen($rest) >= 2) {
                    return $rest;
                }
            }
        }

        return $title;
    }
}
