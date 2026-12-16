<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        /*
        | Bukti transfer pembayaran — disk LOKAL PRIVAT di VPS. Root default
        | storage/app/private (di luar public/, tidak dilayani Nginx). Untuk
        | persistensi lintas release set PAYMENT_PROOF_ROOT ke direktori di
        | luar folder rilis (mis. /var/lib/favor/private). Tanpa 'url' dan
        | 'serve' false: satu-satunya jalan baca adalah endpoint admin
        | terotorisasi (transactions.payment-proof).
        */
        'payment_proofs' => [
            'driver' => 'local',
            'root' => env('PAYMENT_PROOF_ROOT', storage_path('app/private')),
            'visibility' => 'private',
            'serve' => false,
            'throw' => true,
            'report' => false,
            'permissions' => [
                'file' => ['public' => 0640, 'private' => 0640],
                'dir' => ['public' => 0750, 'private' => 0750],
            ],
        ],

        /*
        | Cloudflare R2 — disk S3-compatible siap pakai untuk integrasi baru.
        | Aktifkan hanya setelah kredensial R2_* diisi & diuji koneksinya.
        | Selama development lokal, FILESYSTEM_DISK tetap 'local' dan
        | MEDIA_DISK tetap 'public'.
        */
        'r2' => [
            'driver' => 's3',
            'key' => env('R2_ACCESS_KEY_ID'),
            'secret' => env('R2_SECRET_ACCESS_KEY'),
            'region' => env('R2_REGION', 'auto'),
            'bucket' => env('R2_BUCKET'),
            'url' => env('R2_URL', env('R2_PUBLIC_URL')),
            'endpoint' => env('R2_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'throw' => false,
            'report' => false,
        ],

        /*
        | LEGACY: Cloudflare R2 TIDAK dipakai FAVOR (keputusan operasional
        | Tahap 10). Disk r2_* dipertahankan hanya agar kode migrasi lama valid.
        |
        | Cloudflare R2 — bucket PUBLIK (aset storefront: banner, artikel,
        | kategori layanan, produk legacy). R2 kompatibel S3, jadi driver
        | tetap 's3' dengan endpoint R2. 'url' diisi domain kustom R2
        | (image.aligo.id) supaya Storage::disk('r2_public')->url($path)
        | menghasilkan URL final tanpa perlu panggilan API (murni string
        | concat oleh Flysystem) — lihat App\Support\Media::publicUrl().
        |
        | Kredensial (R2_PUBLIC_*) SENGAJA TERPISAH dari disk r2_private di
        | bawah — token R2 ini hanya diberi akses ke bucket 'aligo-assets'.
        | JANGAN pernah menyatukan kembali jadi satu pasang key/secret untuk
        | kedua disk: itu menghilangkan proteksi "token publik yang bocor
        | tidak bisa dipakai baca bukti transfer" yang justru jadi alasan
        | kredensial ini dipisah sejak awal.
        |
        | 'throw' sengaja true (beda dari disk lain di file ini): tooling
        | migrasi (storage:migrate-r2) dan diagnosis (storage:diagnose-r2)
        | butuh exception nyata saat R2 gagal, bukan kegagalan senyap.
        */
        'r2_public' => [
            'driver' => 's3',
            'key' => env('R2_PUBLIC_ACCESS_KEY_ID'),
            'secret' => env('R2_PUBLIC_SECRET_ACCESS_KEY'),
            'region' => env('R2_REGION', 'auto'),
            'bucket' => env('R2_PUBLIC_BUCKET'),
            'url' => env('R2_PUBLIC_URL'),
            'endpoint' => env('R2_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

        /*
        | Cloudflare R2 — bucket PRIVATE (bukti transfer pembayaran).
        | Kredensial (R2_PRIVATE_*) TERPISAH dari r2_public di atas — token
        | ini hanya diberi akses ke bucket 'aligo-private'. TIDAK ADA fallback
        | ke R2_PUBLIC_* kalau R2_PRIVATE_* kosong: kredensial kosong harus
        | gagal jelas (SignatureDoesNotMatch/AccessDenied dari R2), bukan
        | diam-diam terautentikasi pakai token bucket lain.
        |
        | SENGAJA TIDAK ADA key 'url' di sini: kalau suatu saat kode salah
        | memanggil Storage::disk('r2_private')->url($path), Flysystem akan
        | gagal/membuang exception alih-alih diam-diam mengembalikan URL
        | publik ke bucket privat — lihat storage:diagnose-r2 yang menguji
        | invariant ini secara eksplisit. Akses baca HANYA lewat
        | ->temporaryUrl() (presigned, kedaluwarsa), lihat
        | VipTransaction::getPaymentProofUrlAttribute().
        */
        'r2_private' => [
            'driver' => 's3',
            'key' => env('R2_PRIVATE_ACCESS_KEY_ID'),
            'secret' => env('R2_PRIVATE_SECRET_ACCESS_KEY'),
            'region' => env('R2_REGION', 'auto'),
            'bucket' => env('R2_PRIVATE_BUCKET'),
            'endpoint' => env('R2_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
