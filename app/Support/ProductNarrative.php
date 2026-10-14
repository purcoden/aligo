<?php

namespace App\Support;

/**
 * Narasi SEO halaman produk, dirakit dari payload yang sama dengan panel
 * pembelian (StorefrontController::purchasePayload). Hanya memuat fakta yang
 * bisa dibuktikan dari data: jumlah nominal, harga terendah, data tujuan, dan
 * layanan ALIGO. Tanpa klaim "termurah/terpercaya".
 */
class ProductNarrative
{
    /**
     * @param  array<string, mixed>  $detail  hasil purchasePayload()
     * @return array{heading: string, paragraphs: list<string>, tips: list<string>}
     */
    public static function build(array $detail): array
    {
        $name  = (string) ($detail['name'] ?? '');
        $type  = self::type($detail);
        $prices = [];
        foreach ($detail['categories'] ?? [] as $group) {
            foreach ($group['items'] ?? [] as $item) {
                if (! empty($item['soldOut'])) {
                    continue;
                }
                $prices[] = $item['price'] ?? null;
            }
        }
        $count  = count($prices);
        $valid  = array_filter($prices, fn ($v) => is_numeric($v) && $v > 0);
        $min    = $valid ? min($valid) : null;

        $verb   = preg_match('/^(top ?up|beli|voucher)/i', $name) ? '' : ($type === 'game' ? 'Top Up ' : 'Beli ');
        $title  = $verb . $name;
        $target = self::target($detail);

        $heading = $count > 1
            ? "{$title} Otomatis, Pilih dari {$count} Nominal"
            : "{$title} Otomatis dan Cepat";

        $price = $count > 0 && $min
            ? ($count > 1
                ? "Tersedia {$count} pilihan nominal mulai Rp" . number_format($min, 0, ',', '.') . ', jadi kamu bisa memilih sesuai kebutuhan.'
                : 'Harga mulai Rp' . number_format($min, 0, ',', '.') . '.')
            : '';

        $intro = match ($type) {
            'game' => "{$title} di ALIGO cukup dengan {$target}, tanpa perlu membagikan password akun. {$price}",
            'token' => "{$title} online di ALIGO cukup dengan {$target}. Token dikirim otomatis setelah pembayaran terkonfirmasi, tanpa antre dan tanpa ke loket. {$price}",
            'data' => "{$title} di ALIGO cukup dengan {$target}. Paket langsung diproses otomatis, jadi kuota tidak perlu menunggu lama. {$price}",
            'saldo' => "Isi {$name} lewat ALIGO cukup dengan {$target}. Saldo diproses otomatis setelah pembayaran terkonfirmasi. {$price}",
            default => "{$title} di ALIGO diproses otomatis, tanpa perlu chat admin untuk memesan. {$price}",
        };

        $paragraphs = [
            trim($intro),
            'Setelah pembayaran terkonfirmasi, pesanan diproses otomatis tanpa menunggu admin. Layanan buka 24 jam, jadi kamu bisa memesan kapan saja, termasuk malam hari dan hari libur.',
            'Pilih metode pembayaran yang paling nyaman saat checkout, seperti QRIS, e-wallet, virtual account bank, atau gerai retail. Status pesanan bisa dicek kapan saja lewat menu Cek Transaksi.',
        ];

        $tips = array_values(array_filter([
            $detail['noTarget'] ?? false ? null : 'Periksa kembali ' . $target . ' sebelum membayar agar pesanan sampai ke tujuan yang tepat.',
            'Gunakan email dan nomor WhatsApp aktif agar bukti pesanan sampai ke kamu.',
            'Simpan nomor invoice untuk mengecek status pesanan.',
            'Butuh bantuan? Admin siap membantu lewat WhatsApp, aktif 24 jam.',
        ]));

        return compact('heading', 'paragraphs', 'tips');
    }

    private static function type(array $detail): string
    {
        $haystack = mb_strtolower(($detail['name'] ?? '') . ' ' . ($detail['kindLabel'] ?? ''));

        return match (true) {
            str_contains($haystack, 'game') => 'game',
            (bool) preg_match('/\b(pln|token listrik)\b/', $haystack) => 'token',
            (bool) preg_match('/telkomsel|\bxl\b|axis|indosat|\btri\b|smartfren|by\.?u|paket data|pulsa/', $haystack) => 'data',
            (bool) preg_match('/\b(dana|gopay|ovo|shopeepay|linkaja)\b|e-?wallet/', $haystack) => 'saldo',
            default => 'umum',
        };
    }

    /** Frasa data tujuan, mis. "User ID dan Zone ID" atau "nomor tujuan". */
    private static function target(array $detail): string
    {
        if (! empty($detail['noTarget'])) {
            return 'nomor WhatsApp aktif';
        }

        $label = mb_strtolower((string) ($detail['idLabel'] ?? 'data tujuan'));
        $zone  = $detail['zoneLabel'] ?? null;

        return $zone ? $label . ' dan ' . mb_strtolower((string) $zone) : $label;
    }
}
