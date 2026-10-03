<?php

namespace App\Support;

use App\Models\VipTransaction;
use Illuminate\Support\Facades\Cache;

/**
 * Isi ticker "order berjalan" di header.
 *
 * Situs statis memakai daftar nama karangan di partials/config.php. Di sini
 * datanya transaksi sukses yang sebenarnya — bukti sosial palsu tidak ada
 * gunanya begitu pelanggan sadar namanya tidak pernah berganti.
 *
 * Nama pemesan DISENSOR di layer tampilan saja (maskName()); kolom
 * customer_name di database/order tidak diubah. Aturan:
 *   - lebih dari 4 karakter: 2 awal + "***" + 2 akhir ("Andika" -> "An***ka")
 *   - 4 karakter atau kurang: 1-2 awal + "***" ("Rio" -> "Ri***", "Ay" -> "A***")
 *
 * Ini fungsi privat khusus kelas ini, TIDAK dipakai leaderboard
 * (App\Support\LeaderboardBoard punya maskName() sendiri, terpisah, dan
 * sumber datanya dummy — lihat komentar kelas itu). Mengubah kelas ini
 * tidak menyentuh leaderboard sama sekali.
 *
 * Query-nya di-cache karena header ikut dirender di setiap halaman storefront.
 */
class StorefrontTicker
{
    /** @return array<int, array{user: string, text: string}> */
    public function items(): array
    {
        $limit = (int) config('storefront.ticker.limit', 8);
        $ttl   = (int) config('storefront.ticker.ttl', 120);

        // Key diganti supaya entri lama (nama lengkap) tidak tersaji dari cache.
        return Cache::remember('storefront.ticker.masked',$ttl, function () use ($limit) {
            return VipTransaction::query()
                ->with('service:id,name')
                ->where('status', VipTransaction::STATUS_SUCCESS)
                ->latest('id')
                ->limit($limit)
                ->get()
                ->map(fn(VipTransaction $trx) => [
                    'user' => self::maskName($trx->customer_name),
                    'text' => 'membeli ' . ServiceLabel::short($trx->service?->name, 48),
                ])
                ->filter(fn(array $row) => $row['user'] !== '' && $row['text'] !== 'membeli ')
                ->values()
                ->all();
        });
    }

    /**
     * Sensor nama untuk tampilan publik. Spasi dirapikan dulu; nama kosong
     * jatuh ke "Pelanggan" (tanpa sensor). Aman untuk null dan multibyte.
     */
    public static function maskName(?string $name): string
    {
        $trimmed = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');

        if ($trimmed === '') {
            return 'Pelanggan';
        }

        $length = mb_strlen($trimmed);

        if ($length > 4) {
            return mb_substr($trimmed, 0, 2) . '***' . mb_substr($trimmed, -2);
        }

        // Selalu sisakan minimal satu karakter tersembunyi: 1-2 huruf -> 1 awal, 3-4 -> 2 awal.
        return mb_substr($trimmed, 0, $length >= 3 ? 2 : 1) . '***';
    }
}
