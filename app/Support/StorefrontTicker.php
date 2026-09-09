<?php

namespace App\Support;

use App\Models\VipTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Isi ticker "order berjalan" di header.
 *
 * Situs statis memakai daftar nama karangan di partials/config.php. Di sini
 * datanya transaksi sukses yang sebenarnya — bukti sosial palsu tidak ada
 * gunanya begitu pelanggan sadar namanya tidak pernah berganti.
 *
 * Nama pemesan dipotong jadi nama depan + inisial ("Rizky A."): ticker ini
 * tampil di halaman publik, dan nama lengkap pelanggan bukan milik kita untuk
 * dipajang.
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
                    'user' => $this->maskName($trx->customer_name),
                    'text' => 'membeli ' . ServiceLabel::short($trx->service?->name, 48),
                ])
                ->filter(fn(array $row) => $row['user'] !== '' && $row['text'] !== 'membeli ')
                ->values()
                ->all();
        });
    }

    private function maskName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $parts = array_values(array_filter($parts));

        if ($parts === []) {
            return 'Pelanggan';
        }

        $first = Str::ucfirst(Str::lower($parts[0]));

        return count($parts) > 1
            ? $first . ' ' . Str::upper(Str::substr($parts[1], 0, 1)) . '.'
            : $first;
    }
}
