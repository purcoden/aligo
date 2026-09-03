<?php

/*
| Sumber tunggal ukuran gambar. Dipakai oleh aturan validasi `dimensions:`
| di controller sekaligus teks bantuan dan pengecekan sisi klien di Blade,
| supaya angkanya tidak pernah beda di tiga tempat.
*/

return [

    'banner' => [
        'folder'      => 'banners',
        'width'       => 1974,
        'height'      => 797,
        'thumb_width' => 480,
        'max_kb'      => 4096,
        'required'    => true,
    ],

    /*
    | 2:3 mengikuti kartu katalog storefront (kelas aspect-4/6 di bundle
    | Tailwind). Sebelumnya 256x341 (3:4), yang membuat gambar unggahan
    | terpotong di kartu.
    */
    'service_category' => [
        'folder'      => 'service-categories',
        'width'       => 256,
        'height'      => 384,
        'thumb_width' => 256,
        'max_kb'      => 1024,
        'required'    => false,
    ],

    'mimes' => ['jpg', 'jpeg', 'png', 'webp'],

];
