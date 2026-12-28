<?php

namespace App\Support;

use App\Models\VipTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bahan notifikasi pembelian di beranda (public/assets/js/social-proof.js).
 *
 * Hanya TRANSAKSI NYATA: status sukses, masih dalam jendela waktu (storefront.social_proof.window_hours),
 * dan layanan + kategorinya masih aktif/dijual di katalog. Tidak ada data karangan; bila tidak ada
 * transaksi yang memenuhi syarat hasilnya kosong dan notifikasi tidak dirender.
 *
 * Privasi: hanya NAMA DEPAN yang keluar (kata pertama dari customer_name, huruf saja), tanpa nama belakang,
 * email, telepon, kode transaksi, atau ID. Nama unik (tanpa duplikat). Kapitalisasi acak dilakukan di klien.
 */
class SocialProofFeed
{
    /** Nama depan yang bukan nama orang (tamu/uji/placeholder) tidak ditampilkan. */
    private const BLOCKED = ['pelanggan', 'tamu', 'guest', 'admin', 'test', 'tes', 'testing', 'user', 'customer', 'anonim', 'anonymous', 'nama'];

    /** @return array<int, array{name: string, product: string, item: string, at: string}> */
    public function items(): array
    {
        $ttl = (int) config('storefront.social_proof.cache_ttl', 120);

        // Beranda tidak boleh gagal karena notifikasi: kegagalan query berarti tidak ada notifikasi (tersembunyi).
        try {
            return Cache::remember('storefront.social_proof.real', $ttl, fn() => $this->build());
        } catch (Throwable $e) {
            Log::warning('Notifikasi pembelian dinonaktifkan sementara (' . $e::class . ').');

            return [];
        }
    }

    /** @return array<int, array{name: string, product: string, item: string, at: string}> */
    private function build(): array
    {
        $cfg    = (array) config('storefront.social_proof', []);
        $hours  = max(1, (int) ($cfg['window_hours'] ?? 72));
        $limit  = max(1, (int) ($cfg['limit'] ?? 30));
        $cutoff = now()->subHours($hours);

        $rows = VipTransaction::query()
            ->with(['service:id,name,service_category_id', 'service.serviceCategory:id,label,name'])
            ->where('status', VipTransaction::STATUS_SUCCESS)
            // Batasi rentang created_at terlebih dahulu agar index idx_vip_trx_created_at terpakai
            // sebelum evaluasi COALESCE(paid_at, created_at) untuk pesanan yang dibayar belakangan.
            ->where('created_at', '>=', $cutoff->copy()->subHours(24))
            ->whereRaw('COALESCE(paid_at, created_at) >= ?', [$cutoff])
            ->whereHas('service', fn($q) => $q->sellable())
            ->whereHas('service.serviceCategory', fn($q) => $q->storefront())
            ->orderByRaw('COALESCE(paid_at, created_at) DESC')
            ->limit(300)
            ->get(['id', 'vip_service_id', 'customer_name', 'paid_at', 'created_at']);

        $seen = [];
        $out  = [];
        foreach ($rows as $trx) {
            $name = self::firstName($trx->customer_name);
            $key  = $name === null ? '' : mb_strtolower($name);
            if ($name === null || isset($seen[$key])) {
                continue;
            }
            $category = $trx->service?->serviceCategory;
            $product  = (string) ($category?->label ?: $category?->name);
            $item     = ServiceLabel::short($trx->service?->name, 40);
            $at       = $trx->paid_at ?? $trx->created_at;
            if ($product === '' || $item === '' || $at === null) {
                continue;
            }

            $seen[$key] = true;
            $out[]      = ['name' => $name, 'product' => $product, 'item' => $item, 'at' => $at->toIso8601String()];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * Nama depan aman tampil: kata pertama, hanya huruf (2-14), bukan placeholder. null bila tidak layak.
     * Email, nomor, dan nama yang memuat angka/simbol ditolak seluruhnya.
     */
    public static function firstName(?string $fullName): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $fullName) ?? '');
        if ($text === '' || preg_match('/[@\d]/u', $text) === 1) {
            return null;
        }
        $first = explode(' ', $text)[0];
        if (preg_match('/^\p{L}{2,14}$/u', $first) !== 1) {
            return null;
        }
        $lower = mb_strtolower($first);
        if (in_array($lower, self::BLOCKED, true)) {
            return null;
        }

        return mb_strtoupper(mb_substr($lower, 0, 1)) . mb_substr($lower, 1);
    }
}
