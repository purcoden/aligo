<?php

namespace App\Services\FlashSale;

use App\Models\FlashSaleIpClaim;
use App\Models\FlashSaleItem;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Throwable;
use Illuminate\Support\Collection;

/**
 * Satu-satunya tempat yang memutuskan apakah sebuah layanan sedang berharga
 * Flash Sale. Dipakai tiga pihak dengan aturan yang SAMA:
 *
 *  - OrderService::draft()      -> harga yang benar-benar ditagih (claim() terkunci);
 *  - StorefrontController       -> harga di halaman produk (itemsFor());
 *  - beranda                    -> kartu marquee (homepageItems()).
 *
 * Aturan "boleh dapat harga promo":
 *  - kind game/prepaid dan bukan joki (selalu 1 unit per pesanan);
 *  - jumlah pesanan tepat 1;
 *  - item aktif di Flash Sale aktif yang sedang berjalan;
 *  - kuota belum habis;
 *  - IP pembeli belum memakai jatah "1 IP = 1 pembelian" di Flash Sale itu
 *    (App\Support\FlashSaleIp; tanpa IP yang bisa dipercaya batas ini dilewati);
 *  - harga promo TIDAK lebih mahal dari harga normal saat ini (sell_price bisa
 *    turun lewat sinkronisasi/margin; promo tidak boleh pernah menaikkan harga
 *    pelanggan). Promo == normal sah: harga coret murni anchor marketing.
 *
 * Harga yang ditagih SELALU promo_price. compare_at_price (harga coret) hanya
 * tampilan: tidak pernah dipakai untuk checkout, margin, maupun seleksi.
 */
class FlashSalePricing
{
    /** @var array<int, string> */
    public const ELIGIBLE_KINDS = [VipService::KIND_GAME, VipService::KIND_PREPAID];

    public function isEligibleService(VipService $service): bool
    {
        return in_array($service->kind, self::ELIGIBLE_KINDS, true)
            && !data_get($service->meta, 'joki');
    }

    /**
     * Item yang menang untuk $service pada pesanan sungguhan, TANPA batas IP (dipakai
     * tes/alat yang tidak membawa IP). Lihat claimFor() untuk jalur checkout.
     */
    public function claim(VipService $service, int $quantity): ?FlashSaleItem
    {
        return $this->claimFor($service, $quantity, null)[0];
    }

    /**
     * Jalur checkout. Dipanggil di dalam DB::transaction: baris item dikunci
     * (lockForUpdate) sampai pesanan tercatat, jadi dua checkout bersamaan tidak bisa
     * sama-sama melihat "sisa 1". Urutan kunci berdasarkan id supaya tidak deadlock.
     *
     * Batas "1 IP = 1 pembelian per Flash Sale" ditegakkan DI SINI, atomik: baris
     * flash_sale_ip_claims (UNIQUE flash_sale_id + ip_hash) dikunci/dibuat dalam transaksi
     * yang sama dengan pesanannya (lihat reserveIp()). Kandidat yang Flash Sale-nya sudah
     * dipakai IP ini dilewati; bila semuanya terpakai, tidak ada promo (harga normal).
     *
     * Setelah pesanan dibuat, pemanggil WAJIB memanggil attachIpClaim().
     *
     * @return array{0: ?FlashSaleItem, 1: bool} [item pemenang, true bila promo ada tetapi
     *                                           ditolak karena jatah IP sudah terpakai]
     */
    public function claimFor(VipService $service, int $quantity, ?string $ipHash): array
    {
        if ($quantity !== 1 || !$this->isEligibleService($service)) {
            return [null, false];
        }

        $normal = $service->sellPriceFor(1);

        $candidates = FlashSaleItem::query()
            ->running()
            ->where('vip_service_id', $service->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn(FlashSaleItem $item) => $item->promo_price <= $normal && $item->soldCount() < $item->quota)
            ->sortBy([['promo_price', 'asc'], ['id', 'asc']])
            ->values();

        if ($candidates->isEmpty()) {
            return [null, false];
        }

        if ($ipHash === null) {
            return [$candidates->first(), false];
        }

        foreach ($candidates as $item) {
            if ($this->reserveIp((int) $item->flash_sale_id, $ipHash)) {
                return [$item, false];
            }
        }

        return [null, true];
    }

    /**
     * Ambil jatah IP untuk sebuah Flash Sale, atomik. true = jatah milik transaksi ini
     * (baris terkunci sampai commit); false = IP ini masih punya pesanan Flash Sale yang
     * menahan kuota di Flash Sale itu.
     *
     * UNIQUE (flash_sale_id, ip_hash) menyatukan semua request bersamaan: yang kedua
     * menunggu commit yang pertama, lalu gagal insert / melihat baris yang sudah terpakai.
     * Baris lama yang pesanannya sudah mati dipakai ulang.
     */
    private function reserveIp(int $flashSaleId, string $ipHash): bool
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $claim = FlashSaleIpClaim::query()
                ->where('flash_sale_id', $flashSaleId)
                ->where('ip_hash', $ipHash)
                ->lockForUpdate()
                ->first();

            if ($claim !== null) {
                return !$claim->holdsQuota(latest: true);
            }

            try {
                FlashSaleIpClaim::create(['flash_sale_id' => $flashSaleId, 'ip_hash' => $ipHash]);

                return true;
            } catch (UniqueConstraintViolationException) {
                // Request lain dengan IP yang sama menang lomba: ulangi dan baca barisnya.
            }
        }

        return false;
    }

    /** Hubungkan jatah IP dengan pesanan yang baru dibuat (dalam transaksi yang sama). */
    public function attachIpClaim(int $flashSaleId, string $ipHash, VipTransaction $transaction): void
    {
        FlashSaleIpClaim::query()
            ->where('flash_sale_id', $flashSaleId)
            ->where('ip_hash', $ipHash)
            ->update(['vip_transaction_id' => $transaction->getKey()]);
    }

    /**
     * Buang item dari Flash Sale yang jatah IP-nya sudah dipakai $ipHash (tampilan:
     * pembeli yang tidak akan mendapat promo juga tidak boleh melihat harga promo).
     *
     * @param  Collection<int, FlashSaleItem> $items
     * @return Collection<int, FlashSaleItem>
     */
    private function withoutIpUsed(Collection $items, ?string $ipHash): Collection
    {
        if ($ipHash === null || $items->isEmpty()) {
            return $items;
        }

        $used = FlashSaleIpClaim::query()
            ->where('ip_hash', $ipHash)
            ->whereIn('flash_sale_id', $items->pluck('flash_sale_id')->unique())
            ->get()
            ->filter(fn(FlashSaleIpClaim $claim) => $claim->holdsQuota())
            ->pluck('flash_sale_id');

        return $items->reject(fn(FlashSaleItem $item) => $used->contains($item->flash_sale_id))->values();
    }

    /**
     * True bila ADA promo yang sah untuk layanan-layanan ini tetapi tidak berlaku untuk
     * $ipHash karena jatah IP-nya sudah terpakai (untuk catatan di halaman produk).
     *
     * @param Collection<int, VipService> $services
     */
    public function isBlockedByIp(Collection $services, ?string $ipHash): bool
    {
        return $ipHash !== null
            && $this->itemsFor($services)->isNotEmpty()
            && $this->itemsFor($services, $ipHash)->isEmpty();
    }

    /**
     * Item yang berlaku untuk tiap layanan di $services (tanpa kunci — hanya
     * untuk tampilan; harga yang ditagih tetap diputuskan ulang oleh claim()).
     *
     * @param  Collection<int, VipService> $services
     * @return Collection<int, FlashSaleItem> dikunci id layanan
     */
    public function itemsFor(Collection $services, ?string $ipHash = null): Collection
    {
        $eligible = $services->filter(fn(VipService $s) => $this->isEligibleService($s))->keyBy('id');

        if ($eligible->isEmpty()) {
            return collect();
        }

        $items = FlashSaleItem::query()
            ->running()
            ->whereIn('vip_service_id', $eligible->keys())
            ->get();

        return $this->withAvailability($this->withoutIpUsed($items, $ipHash))
            ->filter(fn(FlashSaleItem $item) => $item->promo_price <= $eligible[$item->vip_service_id]->sellPriceFor(1))
            ->sortBy([['promo_price', 'asc'], ['id', 'asc']])
            ->unique('vip_service_id')
            ->keyBy('vip_service_id');
    }

    /**
     * Item untuk kartu marquee di beranda, urut sort_order. Hanya yang layanannya
     * sungguh bisa dijual dan lebih murah dari harga normal; yang kuotanya habis
     * dibuang kecuali $includeSoldOut (marquee menampilkannya sebagai "Habis").
     * Relasi service.serviceCategory sudah dimuat.
     *
     * @return Collection<int, FlashSaleItem> setiap item membawa ->sold_count
     */
    public function homepageItems(bool $includeSoldOut = false, ?string $ipHash = null): Collection
    {
        $items = FlashSaleItem::query()
            ->running()
            ->whereHas('service', fn($q) => $q->sellable()->whereIn('kind', self::ELIGIBLE_KINDS))
            ->with(['service.serviceCategory', 'flashSale'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $this->withAvailability($this->withoutIpUsed($items, $ipHash), $includeSoldOut)
            ->filter(function (FlashSaleItem $item) {
                $service  = $item->service;
                $category = $service->serviceCategory;

                return $category !== null
                    && $category->is_active
                    && !$category->is_blocked_from_sale
                    && $this->isEligibleService($service)
                    && $item->promo_price <= $service->sellPriceFor(1);
            })
            ->values();
    }

    /**
     * Pesanan Flash Sale yang dilunasi TERLAMBAT (setelah EXPIRED/FAILED). Uangnya
     * sudah masuk, jadi pesanan tetap dilayani pada harga promo yang sudah dibekukan
     * — TIDAK ada repricing, penolakan, atau perubahan alur pembayaran. Di sini hanya
     * diperiksa apakah kuota kini terlampaui (unit sudah dipakai pembeli lain setelah
     * masa tahan lewat); bila ya, admin diberi penanda + email (OrderAttention) untuk
     * memutuskan sendiri. Tidak pernah melempar: tidak boleh mengganggu callback bayar.
     */
    public function flagLateRevival(VipTransaction $transaction, int $itemId): void
    {
        try {
            $item = FlashSaleItem::find($itemId);

            if ($item === null) {
                return;
            }

            $sold = $item->soldCount(); // pesanan ini (kini lunas) sudah ikut terhitung

            if ($sold > $item->quota) {
                Log::warning("Flash Sale item #{$item->id}: pembayaran terlambat {$transaction->reference} membuat kuota terlampaui ({$sold}/{$item->quota}).");

                app(OrderAttention::class)->flag(
                    $transaction,
                    OrderAttention::FLASH_QUOTA_EXCEEDED,
                    "Kuota {$item->quota}, terpakai {$sold}. Harga promo Rp" . number_format($transaction->sell_price, 0, ',', '.') . ' tetap dipakai.'
                );
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Item Flash Sale terbaik per kategori (id kategori => item), untuk kartu
     * katalog/populer/pencarian. Bahannya HARUS hasil homepageItems() — sudah
     * disaring aturan yang sama dengan checkout — jadi kategori tanpa promo yang
     * sah tidak pernah punya entri. Yang dipilih promo termurah (seri: diskon
     * terbesar), sama dengan item yang dimenangkan claim() untuk layanan itu.
     *
     * @param  Collection<int, FlashSaleItem> $validItems
     * @return Collection<int, FlashSaleItem>
     */
    public function bestByCategory(Collection $validItems): Collection
    {
        return $validItems
            ->groupBy(fn(FlashSaleItem $item) => $item->service->service_category_id)
            ->map(fn(Collection $items) => $items
                ->sortBy([['promo_price', 'asc'], ['compare_at_price', 'desc'], ['id', 'asc']])
                ->first());
    }

    /**
     * Menempelkan ->sold_count dan ->is_flash_sold_out, lalu membuang item yang
     * kuotanya habis (kecuali $keepSoldOut, dipakai marquee untuk state "Habis").
     * Satu query agregat untuk semua item, bukan satu per item.
     *
     * @param  Collection<int, FlashSaleItem> $items
     * @return Collection<int, FlashSaleItem>
     */
    private function withAvailability(Collection $items, bool $keepSoldOut = false): Collection
    {
        if ($items->isEmpty()) {
            return $items;
        }

        $live = VipTransaction::query()
            ->selectRaw('flash_sale_item_id, COUNT(*) as total')
            ->whereIn('flash_sale_item_id', $items->pluck('id'))
            ->holdingFlashQuota()
            ->groupBy('flash_sale_item_id')
            ->pluck('total', 'flash_sale_item_id');

        return $items
            ->each(fn(FlashSaleItem $item) => $item->setAttribute(
                'sold_count',
                $item->sold_offset + (int) ($live[$item->id] ?? 0)
            ))
            ->each(fn(FlashSaleItem $item) => $item->setAttribute('is_flash_sold_out', $item->sold_count >= $item->quota))
            ->filter(fn(FlashSaleItem $item) => $keepSoldOut || !$item->is_flash_sold_out)
            ->values();
    }
}
