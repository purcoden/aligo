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

    'banner' => [
        'folder'       => 'banners/original',
        'thumb_folder' => 'banners/thumbs',
        'width'        => 1974,
        'height'       => 797,
        'thumb_width'  => 480,
        'max_kb'       => 4096,
        'required'     => true,
    ],

    /*
    | 2:3 mengikuti kartu katalog storefront (kelas aspect-4/6 di bundle
    | Tailwind). Sebelumnya 256x341 (3:4), yang membuat gambar unggahan
    | terpotong di kartu.
    */
    'service_category' => [
        'folder'       => 'service-categories/original',
        'thumb_folder' => 'service-categories/thumbs',
        'width'        => 256,
        'height'       => 384,
        'thumb_width'  => 256,
        'max_kb'       => 1024,
        'required'     => false,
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

];
