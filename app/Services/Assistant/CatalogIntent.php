<?php

namespace App\Services\Assistant;

/**
 * Klasifikasi deterministik untuk pertanyaan katalog UMUM ("ALIGO jual apa aja?", "ada game apa?").
 *
 * Bukan daftar frasa tunggal: pesan dipecah jadi kata, lalu dinilai dari tiga sinyal yang bisa
 * muncul dalam urutan/ejaan bebas (termasuk bahasa informal):
 *   - kata tanya/daftar   (apa, list, daftar, katalog, jenis, ...)
 *   - kata jual/beli/ada  (jual, beli, tersedia, ada, ...) ATAU kata benda katalog (produk, game, ...)
 *   - bukan pertanyaan lain: harga, cara, status, definisi ("apa itu"), dst.
 *
 * Kelas ini hanya menjawab "apakah ini pertanyaan daftar katalog umum, dan jenis apa yang ditanya".
 * Ia tidak menyentuh data: nama produk dan kelompoknya selalu dibaca CatalogContext dari database.
 * Pesan yang menyebut produk tertentu, atau ambigu, TIDAK dianggap umum dan tetap diserahkan ke model.
 */
class CatalogIntent
{
    private const LIST_WORDS = ['apa', 'apaan', 'apakah', 'list', 'daftar', 'katalog', 'catalog', 'macam', 'jenis', 'lihat', 'what', 'which', 'available'];

    private const SELL_WORDS = ['jual', 'jualan', 'menjual', 'dijual', 'tersedia', 'sedia', 'menyediakan', 'beli', 'membeli', 'dibeli', 'order'];

    /** Kata benda katalog umum; juga dipakai sebagai penentu jenis yang ditanya. */
    private const NOUN_WORDS = ['produk', 'product', 'products', 'katalog', 'layanan', 'service', 'kategori', 'item', 'topup', 'top'];

    /**
     * Kata jenis produk (sisi pertanyaan pelanggan) -> kunci grup fungsional katalog
     * (config/catalog_groups.php 'groups', dipetakan per kategori lewat ServiceCategory::resolveGroupKey).
     * Hanya KOSAKATA kueri; daftar produk/kategori tetap dari database dan config katalog, bukan dari sini.
     */
    private const TYPE_GROUPS = [
        'game' => ['topup-game', 'game-login'], 'games' => ['topup-game', 'game-login'],
        'voucher' => ['voucher', 'retail'], 'vouchers' => ['voucher', 'retail'], 'vcr' => ['voucher', 'retail'], 'giftcard' => ['voucher'],
        'pulsa' => ['pulsa', 'pulsa-intl'], 'paket' => ['pulsa'], 'internet' => ['pulsa'], 'kuota' => ['pulsa'],
        'token' => ['pln'], 'listrik' => ['pln'], 'pln' => ['pln'],
        'ewallet' => ['ewallet'], 'wallet' => ['ewallet'], 'saldo' => ['ewallet'], 'emoney' => ['ewallet'],
        'streaming' => ['streaming'], 'langganan' => ['streaming'],
        'sosmed' => ['sosmed'], 'followers' => ['sosmed'],
        'tv' => ['tv'], 'decoder' => ['tv'],
        'aplikasi' => ['apps'], 'apps' => ['apps'],
    ];

    private const PLACE_WORDS = ['aligo', 'sini', 'disini', 'website', 'situs', 'toko', 'kalian', 'kamu', 'anda'];

    /** Pertanyaan jenis lain: biarkan model/jalur lain yang menjawab. */
    private const BLOCK_WORDS = [
        'harga', 'berapa', 'brp', 'murah', 'termurah', 'nominal', 'stok', 'stock', 'ready', 'promo', 'diskon', 'flash', 'sale',
        'cara', 'gimana', 'gmn', 'bagaimana', 'kenapa', 'knp', 'mengapa', 'bayar', 'bayarnya', 'pembayaran', 'status', 'pesanan',
        'transaksi', 'refund', 'batal', 'gagal', 'error', 'itu', 'arti', 'maksud', 'maksudnya', 'pengertian', 'definisi', 'bedanya', 'beda',
        'rekomendasi', 'rekomen', 'terbaik', 'terlaris', 'populer', 'bagus',
    ];

    /**
     * @param  array<int, string> $words kata huruf kecil dari pesan (tanpa tanda baca)
     * @return array{types: array<int, string>, groups: array<int, string>}|null null bila bukan pertanyaan katalog umum
     */
    public function detect(array $words): ?array
    {
        if ($words === [] || count($words) > 14) {
            return null; // kalimat panjang kemungkinan berisi hal lain
        }

        if (array_intersect($words, self::BLOCK_WORDS) !== []) {
            return null;
        }

        $types    = array_values(array_unique(array_intersect($words, array_keys(self::TYPE_GROUPS))));
        $hasList  = array_intersect($words, self::LIST_WORDS) !== [];
        $hasSell  = array_intersect($words, self::SELL_WORDS) !== [];
        $hasNoun  = array_intersect($words, self::NOUN_WORDS) !== [] || $types !== [];
        $hasAda   = in_array('ada', $words, true);
        $hasPlace = array_intersect($words, self::PLACE_WORDS) !== [];

        // "ada token listrik?" / "ada paket internet?" tidak punya kata tanya, tapi jelas daftar jenis.
        $typeExists = $hasAda && $types !== [];

        if (!$typeExists && (!$hasList || !($hasSell || $hasNoun || ($hasAda && $hasPlace)))) {
            return null;
        }

        $groups = [];
        foreach ($types as $type) {
            $groups = array_merge($groups, self::TYPE_GROUPS[$type]);
        }

        return ['types' => $types, 'groups' => array_values(array_unique($groups))];
    }
}
