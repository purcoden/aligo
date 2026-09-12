<?php

/*
| Alamat penerima notifikasi order baru. Terpisah dari MAIL_FROM_ADDRESS
| karena satu bisnis bisa mengirim dari alamat no-reply tapi menerima
| notifikasi ke mailbox operasional yang berbeda.
*/

return [
    'admin_email' => env('MAIL_ADMIN_ADDRESS', 'halo.aligo@gmail.com'),
    'admin_name'  => env('MAIL_ADMIN_NAME', 'Admin ALIGO'),

    /*
    | Logo pada kop email (resources/views/vendor/mail/html/header.blade.php).
    | WAJIB URL absolut yang bisa diakses publik: klien email mengunduh
    | gambarnya sendiri dari internet, bukan lewat server yang me-render
    | Blade — asset()/APP_URL lokal akan tampil sebagai gambar rusak di inbox.
    */
    'logo_url' => env('MAIL_LOGO_URL', 'https://aligo.id/assets/images/general/logo.webp'),
];
