<?php

/*
| Sumber tunggal ukuran gambar. Dipakai oleh aturan validasi `dimensions:`
| di controller sekaligus teks bantuan dan pengecekan sisi klien di Blade,
| supaya angkanya tidak pernah beda di tiga tempat.
|
| 'folder'/'thumb_folder' adalah path TUJUAN UPLOAD BARU di disk R2 publik
| (lihat App\Services\ImageUploadService) — SENGAJA folder terpisah
| ('original' vs 'thumbs'), bukan '{folder}/thumb' seperti struktur lama di
| VPS. Path lama -> baru untuk berkas yang SUDAH ada dipetakan terpisah di
| config/storage_paths.php (dipakai storage:migrate-r2), supaya perubahan
| struktur upload baru tidak tercampur dengan logika migrasi berkas lama.
*/

return [

    // Disk aset publik (banner, kategori, artikel): 'public' = storage/app/public lewat symlink public/storage.
    'disk' => env('MEDIA_DISK', 'public'),

    'banner' => [
        'folder'       => 'banners/original',
        'thumb_folder' => 'banners/thumbs',
        'width'        => 1916,
        'height'       => 709,
        // 960w = varian mobile (lebar tampil ~360-412px x DPR 2-3) untuk srcset
        // banner beranda. Ubah angka ini => jalankan `php artisan media:rebuild-thumbs banner`.
        // Thumbnail LAMA (dibuat sebelum angka ini, atau dimigrasi apa adanya dari VPS) bisa lebih sempit:
        // `media:rebuild-thumbs banner --dry-run` menampilkan lebar nyata vs target, `--stale` membangun
        // ulang hanya yang usang. Banner::srcset memakai lebar NYATA (ledger, hasil media:optimize) bila ada,
        // sehingga descriptor tidak pernah melabeli file sempit sebagai 960w.
        'thumb_width'  => 960,
        'max_kb'       => 4096,
        'required'     => true,
    ],

    /*
    | Menerima rasio 1:1 (rekomendasi — cover game pada umumnya memang
    | persegi) ATAU 2:3 (rasio kartu katalog storefront, kelas aspect-4/6
    | di aligo-ui.css) — BUKAN satu ukuran pixel persis seperti sebelumnya
    | (256x384 wajib exact). Kartu tetap otomatis crop ke 2:3 lewat
    | object-fit:cover (.product-image), jadi upload 1:1 aman: yang
    | terpotong cuma tampilannya di kartu, bukan berkas aslinya —
    | App\Services\ImageUploadService menyimpan berkas asli apa adanya
    | tanpa resize/crop, hanya bikin thumbnail terpisah.
    */
    'service_category' => [
        'folder'             => 'service-categories/original',
        'thumb_folder'       => 'service-categories/thumbs',
        'ratios'             => [[1, 1], [2, 3]],
        'recommended_width'  => 1080,
        'recommended_height' => 1080,
        'thumb_width'        => 256,
        // `sizes` kartu katalog (.product-grid di aligo-ui.css/storefront.css: 2 kolom <360px, 3 kolom <640px,
        // 4 <1024px, 5 <1280px, 6 di atasnya; shell 1200px, padding 16/24px). Ubah grid => ubah ini.
        'card_sizes'         => '(max-width: 359px) calc((100vw - 44px) / 2), (max-width: 429px) calc((100vw - 56px) / 3), (max-width: 639px) calc((100vw - 64px) / 3), (max-width: 1023px) calc((100vw - 104px) / 4), (max-width: 1279px) calc((min(100vw, 1200px) - 144px) / 5), 172px',
        // Lebar varian yang boleh masuk srcset per jenis kartu (varian 'ready' di luar daftar diabaikan,
        // agar kartu katalog tidak berubah saat varian kartu populer ditambahkan). Thumbnail 256w ikut ke keduanya.
        'card_widths'        => [224, 384],
        'popular_widths'     => [128, 192, 384],
        // `sizes` kartu populer (.popular-card__media di aligo-ui.css: lebar 56px, 68px mulai 640px). Ubah CSS => ubah ini.
        'popular_sizes'      => '(min-width: 640px) 68px, 56px',
        'max_kb'             => 1024,
        'required'           => false,
    ],

    /*
    | Gambar utama artikel — dipakai kartu "Kabar" di beranda DAN header
    | halaman detail. 16:10 dipilih supaya satu gambar yang sama enak dilihat
    | di kartu kecil (grid beranda) maupun full-width (halaman detail),
    | tanpa crop berbeda di dua tempat.
    */
    'article' => [
        'folder'       => 'articles/images/original',
        'thumb_folder' => 'articles/images/thumbs',
        'width'        => 1280,
        'height'       => 800,
        'thumb_width'  => 480,
        'max_kb'       => 4096,
        'required'     => true,
    ],

    /*
    | Gambar Open Graph (dibagikan ke WhatsApp/Facebook/Twitter) — opsional,
    | rasio 1.91:1 (1200x630) adalah standar de facto OG image. Kalau admin
    | tidak mengunggah ini, halaman detail jatuh ke gambar utama artikel
    | (lihat Article::getOgImageUrlAttribute()) — rasionya beda dari 16:10,
    | jadi hasilnya mungkin sedikit ter-crop di preview link, tapi tetap
    | tampil, bukan kosong.
    */
    'article_og' => [
        'folder'      => 'articles/og',
        'width'       => 1200,
        'height'      => 630,
        'thumb_width' => null,
        'max_kb'      => 2048,
        'required'    => false,
    ],

    'mimes' => ['jpg', 'jpeg', 'png', 'webp'],

    /*
    | Optimasi gambar Admin (JPEG/PNG -> WebP). Lihat App\Services\ImageOptimization\ImageOptimizer
    | dan `php artisan media:optimize`. Satu pipeline untuk unggahan baru DAN backfill.
    |
    | Berkas asli tidak pernah diubah/dihapus; derivatif disimpan di {folder}/optimized/ pada disk
    | yang sama dan dicatat di tabel image_derivatives. Frontend memakainya hanya bila status 'ready'.
    */
    'optimize' => [
        'enabled' => (bool) env('MEDIA_OPTIMIZE_ENABLED', true),
        // false = frontend selalu memakai berkas asli (tombol darurat), derivatif tetap tersimpan.
        'serve'   => (bool) env('MEDIA_OPTIMIZE_SERVE', true),
        'disk'    => env('MEDIA_OPTIMIZE_DISK', env('MEDIA_DISK', 'public')),

        // Kapan derivatif dibuat untuk unggahan Admin:
        //   queue  (default) = job di antrean `default` setelah original tersimpan; request Admin tidak menunggu.
        //                       Worker terjadwal (routes/console.php) memprosesnya; selama belum 'ready' dipakai original.
        //   inline           = langsung di request (hanya untuk kebutuhan khusus; lebih lambat).
        //   off              = tidak ada optimasi saat unggah (backfill `media:optimize` tetap bisa).
        'mode'             => env('MEDIA_OPTIMIZE_MODE', 'queue'),
        // Perkiraan byte memori per piksel; optimasi dilewati bila tidak muat di memory_limit.
        'memory_factor'    => 6,

        'quality'          => (int) env('MEDIA_OPTIMIZE_QUALITY', 88),
        // Kualitas WebP varian responsif (lebih rendah: sudah diperkecil, dan sumber banner sendiri lossy).
        'variant_quality'  => (int) env('MEDIA_OPTIMIZE_VARIANT_QUALITY', 75),
        // Override kualitas varian per folder original. Kartu katalog memakai q80 (sama dengan thumbnail 256w-nya).
        'variant_quality_by_folder' => [
            'service-categories/original' => 80,
        ],
        // Sisi terpanjang maksimum (px); gambar lebih kecil tidak pernah diperbesar.
        'max_edge'         => (int) env('MEDIA_OPTIMIZE_MAX_EDGE', 2560),
        'max_pixels'       => 40_000_000,
        // Derivatif harus minimal sekian lebih kecil dari sumber; kalau tidak, sumber dibiarkan ('no-gain').
        'min_gain'         => 0.05,
        'min_source_bytes' => 3000,
        'cache_ttl'        => 300,

        // Folder yang SENGAJA tidak dioptimasi: QRIS (harus tetap piksel-persis agar terbaca scanner)
        // dan gambar Open Graph (crawler sosmed tidak selalu mendukung WebP).
        'exclude_folders'  => ['qris-manual', 'articles/og'],

        // Varian responsif (lebar px) yang dibuat SELAIN derivatif utama, per FOLDER original unggahan Admin.
        // Dipakai saat unggah (ImageUploadService) dan harus sama dengan folder di bagian 'banner' di atas.
        // Banner: 720w + 960w (thumbnail, sudah ada) + 1280w + original => srcset di Banner::srcset.
        // 720w menutup viewport ~375-412px @DPR 1.75-2 (butuh 656-760px) yang tadinya jatuh ke 960w;
        // 640w sengaja tidak dibuat: di bawah 656px nyaris tidak ada perangkat yang memilihnya.
        // Varian hanya masuk srcset setelah 'ready' (dibuat + diverifikasi). Original & thumbnail tidak disentuh.
        'variant_folders' => [
            'banners/original' => [720, 1280],
            // Kartu katalog: 224w (mobile DPR<=2, desktop DPR1) + 384w (mobile DPR3, desktop/tablet DPR2),
            // bersama thumbnail 256w di ServiceCategory::display_srcset. Dibuat dari original, bukan dari thumbnail.
            'service-categories/original' => [128, 192, 224, 384],
        ],

        // Kolom gambar yang di-backfill. Kolom QRIS & OG sengaja tidak ada di sini.
        'targets' => [
            // 'variants': lebar varian responsif per kolom (backfill banner yang sudah ada).
            'banner'           => ['table' => 'banners',            'columns' => ['image_path', 'image_thumb'], 'variants' => ['image_path' => [720, 1280]]],
            'service_category' => ['table' => 'service_categories', 'columns' => ['image_path', 'image_thumb'], 'variants' => ['image_path' => [128, 192, 224, 384]]],
            'article'          => ['table' => 'articles',           'columns' => ['image_path', 'image_thumb']],
        ],
    ],

];
