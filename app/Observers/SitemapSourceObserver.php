<?php

namespace App\Observers;

use App\Services\Seo\SitemapGenerator;
use Illuminate\Database\Eloquent\Model;

/**
 * Menyalakan penanda "sitemap perlu dibangun ulang" saat admin (atau sinkronisasi
 * provider) mengubah hal yang menentukan apakah halaman publik ada di sitemap:
 * status aktif, tanggal terbit, slug, nama (heuristik Vilog), status stok, joki.
 * Penulisan berkas dilakukan scheduler (`seo:generate --if-dirty`), bukan di
 * request admin, supaya tidak ada tulis berkas di jalur web.
 *
 * Update massal lewat query builder tidak memicu event model; jadwal penuh
 * per jam di routes/console.php menjadi jaring pengaman (juga untuk artikel
 * terjadwal yang tanggal terbitnya baru lewat).
 */
class SitemapSourceObserver
{
    /** Kolom yang memengaruhi keanggotaan/URL di sitemap, per tabel. */
    private const RELEVANT = [
        'articles'           => ['is_active', 'published_at', 'slug'],
        'service_categories' => ['is_active', 'slug', 'name'],
        'vip_services'       => ['is_active', 'status', 'meta', 'service_category_id'],
    ];

    public function created(Model $model): void
    {
        SitemapGenerator::markDirty();
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged(self::RELEVANT[$model->getTable()] ?? [])) {
            SitemapGenerator::markDirty();
        }
    }

    public function deleted(Model $model): void
    {
        SitemapGenerator::markDirty();
    }
}
