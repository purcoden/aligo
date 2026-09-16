<?php

/*
| Sumber tunggal pemetaan path lama (VPS lokal, disk 'public') -> path baru
| (Cloudflare R2) per entity. Dipakai oleh:
|   - App\Support\ImageUploadService / PaymentService (folder tujuan upload BARU)
|   - App\Console\Commands\MigrateStorageToR2Command (copy VPS -> R2 + update DB)
|   - App\Console\Commands\DiagnoseR2StorageCommand (progres migrasi per entity)
|
| 'old_prefix' dan 'new_prefix' SAMA PERSIS untuk og_image dan payment_proof:
| keduanya cuma pindah DISK, bukan restrukturisasi folder. Command migrasi
| tetap memprosesnya (isi berkas disalin ke R2 di path yang sama) — hanya
| tidak pernah mengubah nilai kolom DB-nya karena stringnya memang tidak
| berubah.
|
| 'table' dicek lewat Schema::hasTable() sebelum entity diproses — 'product'
| dan 'product_image' TIDAK ADA migration pembuat tabelnya di repo ini
| (lihat audit sebelumnya), jadi command harus aman di-skip kalau tabelnya
| ternyata tidak ada di database yang sedang dipakai.
*/

return [

    'banner' => [
        'model'   => \App\Models\Banner::class,
        'table'   => 'banners',
        'disk'    => 'r2_public',
        'columns' => [
            'image_path'  => ['old_prefix' => 'banners', 'new_prefix' => 'banners/original'],
            'image_thumb' => ['old_prefix' => 'banners/thumb', 'new_prefix' => 'banners/thumbs'],
        ],
    ],

    'service_category' => [
        'model'   => \App\Models\ServiceCategory::class,
        'table'   => 'service_categories',
        'disk'    => 'r2_public',
        'columns' => [
            'image_path'  => ['old_prefix' => 'service-categories', 'new_prefix' => 'service-categories/original'],
            'image_thumb' => ['old_prefix' => 'service-categories/thumb', 'new_prefix' => 'service-categories/thumbs'],
        ],
    ],

    'article' => [
        'model'   => \App\Models\Article::class,
        'table'   => 'articles',
        'disk'    => 'r2_public',
        'columns' => [
            'image_path'    => ['old_prefix' => 'articles', 'new_prefix' => 'articles/images/original'],
            'image_thumb'   => ['old_prefix' => 'articles/thumb', 'new_prefix' => 'articles/images/thumbs'],
            'og_image_path' => ['old_prefix' => 'articles/og', 'new_prefix' => 'articles/og'],
        ],
    ],

    /*
    | Modul WooCommerce-import lama. Tidak ada ProductController di repo dan
    | tabelnya tidak ditemukan di database/aligo.sql maupun migration manapun
    | (lihat audit) — diproses HANYA kalau tabelnya ternyata ada di database
    | yang sedang dipakai (verifikasi runtime, bukan asumsi dari kode).
    */
    'product' => [
        'model'   => \App\Models\Product::class,
        'table'   => 'products',
        'disk'    => 'r2_public',
        'columns' => [
            'image_path'  => ['old_prefix' => 'products', 'new_prefix' => 'products/original'],
            'image_thumb' => ['old_prefix' => 'products/thumb', 'new_prefix' => 'products/thumbs'],
        ],
    ],

    'product_image' => [
        'model'   => \App\Models\ProductImage::class,
        'table'   => 'product_images',
        'disk'    => 'r2_public',
        'columns' => [
            'path'  => ['old_prefix' => 'products', 'new_prefix' => 'products/original'],
            'thumb' => ['old_prefix' => 'products/thumb', 'new_prefix' => 'products/thumbs'],
        ],
    ],

    /*
    | Bukti transfer manual — BUCKET PRIVATE. Path tidak direstrukturisasi
    | (tetap 'payment-proofs/'), hanya pindah disk dari 'public' (VPS) ke
    | 'r2_private'. Lihat App\Models\VipTransaction::getPaymentProofUrlAttribute()
    | untuk cara aksesnya (presigned temporaryUrl, bukan URL publik).
    */
    'payment_proof' => [
        'model'   => \App\Models\VipTransaction::class,
        'table'   => 'vip_transactions',
        'disk'    => 'r2_private',
        'columns' => [
            'payment_proof_path' => ['old_prefix' => 'payment-proofs', 'new_prefix' => 'payment-proofs'],
        ],
    ],

];
