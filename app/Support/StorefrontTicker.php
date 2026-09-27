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
 * Nama pemesan ditampilkan LENGKAP persis seperti tersimpan di kolom
 * customer_name (diminta eksplisit, 2026-09-28) — sebelumnya dipotong jadi
 * nama depan + inisial ("Rizky A."). fullName() cuma merapikan spasi
 * berlebih, tidak mengubah huruf besar/kecil aslinya.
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

        return Cache::remember('storefront.ticker', $ttl, function () use ($limit) {
            return VipTransaction::query()
                ->with('service:id,name')
                ->where('status', VipTransaction::STATUS_SUCCESS)
                ->latest('id')
                ->limit($limit)
                ->get()
                ->map(fn(VipTransaction $trx) => [
                    'user' => $this->fullName($trx->customer_name),
                    'text' => 'membeli ' . ServiceLabel::short($trx->service?->name, 48),
                ])
                ->filter(fn(array $row) => $row['user'] !== '' && $row['text'] !== 'membeli ')
                ->values()
                ->all();
        });
    }

    private function fullName(?string $name): string
    {
        $trimmed = trim(preg_replace('/\s+/', ' ', (string) $name) ?? '');

        return $trimmed !== '' ? $trimmed : 'Pelanggan';
    }
}
