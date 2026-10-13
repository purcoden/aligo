<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Customer;
use App\Services\FlashSale\FlashSalePricing;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Merakit entri panel "Informasi Terbaru" beranda dashboard. Struktur mengikuti
 * panel referensi (badge, tanggal, judul, 1-3 baris isi, tautan opsional),
 * tetapi SETIAP entri punya sumber data nyata dan kondisi tampil:
 *
 *   PENTING  pesanan menunggu pembayaran/verifikasi   ← CustomerOrderSummary (hanya bila > 0)
 *   PROMO    Flash Sale berjalan                      ← FlashSalePricing (hanya bila ada)
 *   INFO     pengumuman layanan                       ← Article terbit berkategori "Pengumuman"
 *   INFO     metode pembayaran aktif                  ← PaymentChannelCatalog (pengaturan admin)
 *   INFO     katalog tersedia                         ← katalog aktif (CatalogFilter + storefront scope)
 *   INFO     bantuan & kontak                         ← config('storefront')
 *   INFO     cek status pesanan & ketentuan refund    ← tautan halaman yang sudah ada
 *   BERITA   artikel relevan untuk pelanggan top up   ← Article terbit, kategori di allowlist config
 *
 * Tidak ada klaim jam layanan ("24 jam"), "legal 100%", kecepatan, atau harga
 * yang ditulis tangan di sini. Entri tanpa tanggal sungguhan memakai
 * `date_label` = "Saat ini", bukan tanggal buatan.
 */
class DashboardInfoFeed
{
    /**
     * @param  array<string, array{label: string, categories: Collection}>  $tabs  hasil StorefrontController::catalogTabs()
     * @param  array<string, mixed>  $summary  hasil CustomerOrderSummary::for()
     * @return array<int, array<string, mixed>>
     */
    public static function build(Customer $customer, array $summary, array $tabs, ?string $ipHash = null): array
    {
        $cfg = config('dashboard.info');

        // Satu query artikel untuk pengumuman + berita.
        $articles = Article::query()->published()->latestPublished()->limit(60)->get();

        $entries = array_merge(
            self::unpaid($summary),
            self::flashSale($ipHash),
            self::announcements($articles, (int) $cfg['announcements_limit']),
            self::guides(),
            self::payment(),
            self::security(),
            self::paidButPending(),
            self::refund(),
            self::contact(),
            self::catalog($tabs),
            self::articles($articles, (int) $cfg['articles_limit']),
        );

        return array_slice($entries, 0, (int) $cfg['max_entries']);
    }

    /** @return array<int, array<string, mixed>> */
    private static function unpaid(array $summary): array
    {
        $pay    = (int) $summary['awaiting_payment'];
        $verify = (int) $summary['awaiting_verification'];

        $entries = [];

        if ($pay > 0) {
            $entries[] = self::entry(
                key: 'unpaid', badge: 'Penting', tone: 'warning', icon: 'clock',
                date: null, dateLabel: 'Perlu tindakan',
                title: 'Pesanan menunggu pembayaran',
                body: ["Kamu punya {$pay} pesanan yang belum dibayar. Selesaikan pembayaran sebelum batas waktunya berakhir."],
                link: ['href' => route('storefront.dashboard.history', ['status' => 'unpaid']), 'label' => 'Lihat pesanan'],
            );
        }

        if ($verify > 0) {
            $entries[] = self::entry(
                key: 'verify', badge: 'Info', tone: 'info', icon: 'refresh',
                date: null, dateLabel: 'Dalam proses',
                title: 'Bukti transfer sedang diverifikasi',
                body: ["Ada {$verify} pesanan dengan bukti transfer yang sedang menunggu verifikasi admin."],
                link: ['href' => route('storefront.dashboard.history'), 'label' => 'Lihat riwayat'],
            );
        }

        return $entries;
    }

    /** @return array<int, array<string, mixed>> */
    private static function flashSale(?string $ipHash): array
    {
        try {
            $pricing = app(FlashSalePricing::class);
            $best    = $pricing->bestByCategory($pricing->homepageItems(ipHash: $ipHash))->values();
        } catch (Throwable) {
            return [];
        }

        if ($best->isEmpty()) {
            return [];
        }

        $lines = $best->take(3)->map(function ($item) {
            $name = $item->service->serviceCategory->label ?? $item->service->name ?? 'Produk';

            return $name . ': Rp ' . number_format((int) $item->promo_price, 0, ',', '.')
                . ' (normal Rp ' . number_format((int) $item->compare_at_price, 0, ',', '.') . ', -' . $item->discount_percent . '%)';
        })->all();

        $ends = $best->first()->flashSale?->ends_at;

        return [self::entry(
            key: 'flash', badge: 'Promo', tone: 'promo', icon: 'flame',
            date: null, dateLabel: $ends ? 'Berakhir ' . self::dateTime($ends) : 'Sedang berlangsung',
            title: 'Flash Sale sedang berlangsung',
            body: $lines,
            link: ['href' => route('storefront.home'), 'label' => 'Lihat di beranda'],
        )];
    }

    /** @return array<int, array<string, mixed>> */
    private static function announcements(Collection $articles, int $limit): array
    {
        $keyword = (string) config('dashboard.info.announcement_keyword');

        $items = $articles
            ->filter(fn (Article $a) => self::categoryMatches($a->category, [$keyword]))
            ->take($limit)
            ->map(fn (Article $a) => self::articleEntry($a, 'Pengumuman', 'info', 'info'))
            ->values()
            ->all();

        if ($items !== []) {
            return $items;
        }

        return [self::entry(
            key: 'announcement-none', badge: 'Pengumuman', tone: 'info', icon: 'info',
            date: null, dateLabel: 'Saat ini',
            title: 'Pengumuman layanan',
            body: ['Belum ada pengumuman layanan saat ini.'],
            link: ['href' => route('storefront.articles.index'), 'label' => 'Informasi & Berita'],
        )];
    }

    /** @return array<int, array<string, mixed>> */
    private static function payment(): array
    {
        $ttl = (int) config('dashboard.info.cache_seconds');

        $groups = Cache::remember('dashboard.feed.payment-groups', $ttl, function () {
            try {
                return collect(PaymentChannelCatalog::forStorefront())
                    ->map(fn (array $group, string $key) => ['key' => $key, 'label' => $group['label']])
                    ->values()
                    ->all();
            } catch (Throwable) {
                return [];
            }
        });

        if ($groups === []) {
            return [];
        }

        $labels = implode(', ', array_column($groups, 'label'));
        $body   = [
            "Metode pembayaran yang tersedia saat ini: {$labels}. Metode yang bisa dipilih dapat berbeda tergantung nominal transaksi.",
            'Setiap tagihan punya batas waktu yang ditampilkan di halaman pembayaran. Tagihan yang kedaluwarsa otomatis dibatalkan dan kamu perlu membuat pesanan baru.',
        ];

        if (in_array('manual_transfer', array_column($groups, 'key'), true)) {
            $body[] = 'Sudah transfer manual? Buka pesananmu dari Riwayat Transaksi untuk mengunggah bukti pembayaran.';
        }

        return [self::entry(
            key: 'payment', badge: 'Info', tone: 'info', icon: 'wallet',
            date: null, dateLabel: 'Saat ini',
            title: 'Metode pembayaran',
            body: $body,
        )];
    }

    /** @return array<int, array<string, mixed>> */
    private static function catalog(array $tabs): array
    {
        if ($tabs === []) {
            return [];
        }

        $parts = [];
        foreach ($tabs as $tab) {
            $parts[] = $tab['label'] . ' (' . count($tab['categories']) . ')';
        }

        return [self::entry(
            key: 'catalog', badge: 'Info', tone: 'info', icon: 'grid',
            date: null, dateLabel: 'Saat ini',
            title: 'Katalog yang tersedia',
            body: ['Kategori aktif dan jumlah produknya: ' . implode(', ', $parts) . '.'],
        )];
    }

    /** Panduan memesan (ringkasan FAQ "Bagaimana cara memesan top up di ALIGO?" dan cek ID). */
    private static function guides(): array
    {
        return [
            self::entry(
                key: 'guide-order', badge: 'Panduan', tone: 'info', icon: 'bolt',
                date: null, dateLabel: 'Panduan',
                title: 'Cara top up di ALIGO',
                body: [
                    'Buka Order / Top Up, pilih produk, masukkan ID akun atau nomor tujuan (dan Server untuk game yang memerlukannya), pilih nominal, lalu selesaikan pembayaran.',
                    'Pesanan diproses otomatis setelah pembayaran terkonfirmasi.',
                ],
                link: ['href' => route('storefront.dashboard.order'), 'label' => 'Mulai top up'],
            ),
            self::entry(
                key: 'guide-check-id', badge: 'Panduan', tone: 'info', icon: 'search',
                date: null, dateLabel: 'Panduan',
                title: 'Periksa data tujuan sebelum membayar',
                body: [
                    'Untuk layanan yang mendukungnya, gunakan fitur cek ID otomatis sebelum menyelesaikan pesanan.',
                    'Pesanan yang sudah berhasil diproses ke akun tujuan tidak dapat dibatalkan, jadi periksa ulang ID, Server, atau nomor tujuan.',
                ],
            ),
        ];
    }

    /** Keamanan akun: saran umum (tanpa klaim tentang kebijakan pihak ketiga). */
    private static function security(): array
    {
        return [self::entry(
            key: 'security', badge: 'Keamanan', tone: 'neutral', icon: 'shield',
            date: null, dateLabel: 'Saat ini',
            title: 'Jaga keamanan akunmu',
            body: [
                'Jangan membagikan kata sandi, kode OTP, atau kode verifikasi akun game dan e-wallet kepada siapa pun.',
                'Gunakan kata sandi ALIGO yang kuat dan ubah kapan saja lewat menu Profil & Keamanan.',
            ],
            link: ['href' => route('storefront.dashboard.profile'), 'label' => 'Buka Profil & Keamanan'],
        )];
    }

    /** FAQ: "Saya sudah bayar tapi pesanan belum masuk". */
    private static function paidButPending(): array
    {
        return [self::entry(
            key: 'paid-pending', badge: 'Pembayaran', tone: 'info', icon: 'receipt',
            date: null, dateLabel: 'Panduan',
            title: 'Sudah membayar tapi pesanan belum masuk?',
            body: [
                'Pantau status pesananmu di Riwayat Transaksi. Jika status masih menunggu setelah pembayaran berhasil, konfirmasi pembayaran lewat halaman Konfirmasi Pembayaran atau hubungi admin.',
            ],
            link: ['href' => route('storefront.payment-confirmation'), 'label' => 'Konfirmasi Pembayaran'],
        )];
    }

    /** Ringkasan Refund Policy (isi dan tautan mengikuti halaman yang sudah terbit). */
    private static function refund(): array
    {
        return [self::entry(
            key: 'refund', badge: 'Refund', tone: 'info', icon: 'doc',
            date: null, dateLabel: 'Kebijakan',
            title: 'Bantuan dan pengajuan refund',
            body: [
                'Refund diajukan lewat WhatsApp admin dengan menyertakan nomor invoice dan bukti pembayaran atau status pesanan. Pengaduan sebaiknya diajukan selambat-lambatnya 7×24 jam setelah transaksi.',
                'Pesanan yang datanya benar dan sudah berhasil diproses tidak dapat dibatalkan atau di-refund. Selengkapnya di Refund Policy.',
            ],
            link: ['href' => route('storefront.refund'), 'label' => 'Baca Refund Policy'],
        )];
    }

    /**
     * Kontak admin dari config('storefront'). Nomor WhatsApp hanya ditampilkan bila
     * valid (format internasional Indonesia) dan tautan wa.me-nya sah; email bila
     * formatnya valid. Tidak ada klaim jam layanan.
     */
    private static function contact(): array
    {
        $number = self::whatsappNumber();
        $link   = self::whatsappLink();
        $email  = filter_var((string) config('storefront.email'), FILTER_VALIDATE_EMAIL) ?: null;

        if ($number === null && $email === null) {
            return [];
        }

        $lines = [];
        if ($number !== null) {
            $lines[] = 'WhatsApp admin: ' . $number;
        }
        if ($email !== null) {
            $lines[] = 'Email: ' . $email;
        }
        $lines[] = 'Sertakan nomor invoice saat menghubungi kami.';

        return [self::entry(
            key: 'contact', badge: 'Bantuan', tone: 'info', icon: 'headset',
            date: null, dateLabel: 'Kontak',
            title: 'Hubungi admin ALIGO',
            body: $lines,
            link: $link !== null ? ['href' => $link, 'label' => 'Chat admin', 'external' => true] : null,
        )];
    }

    /** "+62 851-2360-7821" dari config('storefront.whatsapp.number') ("6285123607821"); null bila tidak valid. */
    public static function whatsappNumber(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) config('storefront.whatsapp.number'));

        if (! preg_match('/^62[1-9]\d{7,11}$/', (string) $digits)) {
            return null;
        }

        $local = substr($digits, 2);

        return '+62 ' . substr($local, 0, 3) . '-' . substr($local, 3, 4) . '-' . substr($local, 7);
    }

    public static function whatsappLink(): ?string
    {
        $link = (string) config('storefront.whatsapp.link');

        return preg_match('#^https://wa\.me/62[1-9]\d{7,11}(\?.*)?$#', $link) ? $link : null;
    }

    /** @return array<int, array<string, mixed>> */
    private static function articles(Collection $articles, int $limit): array
    {
        $keywords     = (array) config('dashboard.info.article_categories');
        $announcement = (string) config('dashboard.info.announcement_keyword');

        return $articles
            ->filter(fn (Article $a) => self::categoryMatches($a->category, $keywords)
                && ! self::categoryMatches($a->category, [$announcement]))
            ->take($limit)
            ->map(fn (Article $a) => self::articleEntry($a, 'Berita', 'neutral', 'news'))
            ->values()
            ->all();
    }

    /** @param  array<int, string>  $keywords */
    public static function categoryMatches(?string $category, array $keywords): bool
    {
        if (blank($category)) {
            return false;
        }

        foreach (explode(',', mb_strtolower($category)) as $token) {
            $token = trim($token);

            foreach ($keywords as $keyword) {
                if ($keyword !== '' && str_contains($token, mb_strtolower($keyword))) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function articleEntry(Article $a, string $badge, string $tone, string $icon): array
    {
        return self::entry(
            key: 'article-' . $a->id, badge: $badge, tone: $tone, icon: $icon,
            date: $a->published_at, dateLabel: null,
            title: $a->title,
            body: array_filter([Str::limit(trim((string) $a->excerpt), 140)]),
            link: ['href' => route('storefront.articles.show', $a->slug), 'label' => 'Baca selengkapnya'],
        );
    }

    /**
     * @param  array<int, string>  $body
     * @param  array{href: string, label: string, external?: bool}|null  $link
     * @return array<string, mixed>
     */
    private static function entry(
        string $key, string $badge, string $tone, string $icon,
        ?CarbonInterface $date, ?string $dateLabel, string $title, array $body, ?array $link = null,
    ): array {
        return [
            'key'        => $key,
            'badge'      => $badge,
            'tone'       => $tone,
            'icon'       => $icon,
            'date'       => $date,
            'date_label' => $date ? self::dateTime($date) : $dateLabel,
            'title'      => $title,
            'body'       => array_values($body),
            'link'       => $link,
        ];
    }

    private static function dateTime(CarbonInterface $date): string
    {
        return $date->copy()->locale('id')->translatedFormat('d M Y, H:i') . ' WIB';
    }
}
