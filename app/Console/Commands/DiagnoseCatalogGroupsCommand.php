<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use Illuminate\Console\Command;

/**
 * Temukan kategori aktif & sellable yang jatuh ke grup fallback "Lainnya"
 * (config/catalog_groups.php) alih-alih tab yang seharusnya — persis kelas
 * bug "Voucher Roblox aktif tapi tidak muncul di tab Voucher & Gift Card".
 *
 * Kenapa ini command, bukan otomatis diperbaiki sendiri: ServiceCategory::
 * resolveGroupKey() SENGAJA tidak boleh menebak dari nama (lihat komentar di
 * config/catalog_groups.php) — provider VIPayment tidak mengirim field
 * terstruktur apa pun yang menandai "ini kategori voucher/gift-card", jadi
 * satu-satunya sinyal yang aman adalah kurasi manusia (by_id/by_name di
 * config, atau input_type lewat `data-tujuan:populate`). Kategori BARU dari
 * sinkronisasi — termasuk kategori lama yang providernya mengganti label
 * sehingga baris lama "kehabisan" layanan dan baris baru lahir tanpa kurasi
 * apa pun — tidak mungkin diklasifikasi otomatis tanpa kurasi itu.
 *
 * Command ini tidak menutup celah itu (memang tidak bisa ditutup tanpa
 * menebak), tapi memastikan celah itu TIDAK LAGI DIAM-DIAM: jalankan setelah
 * tiap `vipayment:sync-services` (atau taruh di scheduler) supaya kasus baru
 * ketahuan dari log/CI, bukan dari keluhan pelanggan yang baru sadar produk
 * favoritnya "hilang".
 */
class DiagnoseCatalogGroupsCommand extends Command
{
    protected $signature = 'catalog:diagnose-groups {--kind=}';

    protected $description = 'List kategori aktif & sellable yang jatuh ke grup fallback "Lainnya" — kandidat kategori yang butuh entri by_id/by_name/input_type baru';

    public function handle(): int
    {
        $fallback = config('catalog_groups.fallback', 'lainnya');
        $kind = $this->option('kind');

        $categories = ServiceCategory::query()
            ->storefront()
            ->when($kind, fn ($q, $k) => $q->where('kind', $k))
            ->ordered()
            ->get();

        if ($categories->isEmpty()) {
            $this->info('Tidak ada kategori aktif & sellable untuk diperiksa.');

            return self::SUCCESS;
        }

        $flagged = $categories->filter(fn (ServiceCategory $c) => $c->group_key === $fallback);

        if ($flagged->isEmpty()) {
            $this->info("Semua {$categories->count()} kategori aktif & sellable sudah punya grup selain \"{$fallback}\".");

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('<options=bold>Kategori aktif & sellable yang jatuh ke grup fallback "'.$fallback.'"</>');
        $this->line('Tidak berarti salah — bisa memang belum pernah dipetakan. Periksa satu per satu:');
        $this->line('tambahkan id-nya ke catalog_groups.by_id (dan/atau by_name), atau isi input_type');
        $this->line('lewat "php artisan data-tujuan:populate" bila memang kategori kode-redeem/voucher.');
        $this->newLine();

        $this->table(
            ['ID', 'Kind', 'Nama', 'input_type', 'Layanan Sellable'],
            $flagged->map(fn (ServiceCategory $c) => [
                $c->id,
                $c->kind,
                $c->name,
                $c->input_type ?? '(kosong)',
                $c->services()->sellable()->count(),
            ])
        );

        $this->newLine();
        $this->warn("{$flagged->count()} kategori perlu diperiksa.");

        return self::FAILURE;
    }
}
