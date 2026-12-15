<?php

/*
| Alamat penerima notifikasi order baru. Terpisah dari MAIL_FROM_ADDRESS
| karena satu bisnis bisa mengirim dari alamat no-reply tapi menerima
| notifikasi ke mailbox operasional yang berbeda.
*/

return [
    'admin_email' => env('MAIL_ADMIN_ADDRESS', ''),
    'admin_name' => env('MAIL_ADMIN_NAME', 'Admin FAVOR'),

    /*
    | Saklar kebijakan email: saat go-live hanya 5 email pelanggan yang aktif
    | (OTP verifikasi, reset password, invoice, status pembayaran, top-up
    | berhasil/gagal). Email admin & alert operasional ditunda secara default
    | tanpa menghapus Mailable/fiturnya; aktifkan lewat .env bila diperlukan.
    */
    'admin_emails_enabled' => (bool) env('MAIL_ADMIN_NOTIFICATIONS_ENABLED', false),
    'ops_alerts_enabled' => (bool) env('MAIL_OPS_ALERTS_ENABLED', false),

    /*
    | Logo pada kop email (resources/views/vendor/mail/html/header.blade.php).
    | WAJIB URL absolut yang bisa diakses publik: klien email mengunduh
    | gambarnya sendiri dari internet, bukan lewat server yang me-render
    | Blade — asset()/APP_URL lokal akan tampil sebagai gambar rusak di inbox.
    */
    'logo_url' => env('MAIL_LOGO_URL', ''),

    /*
    | Nomor WhatsApp untuk tombol "Chat via WhatsApp" di email PELANGGAN
    | (lihat resources/views/emails/layouts/base.blade.php). SENGAJA terpisah
    | dari config('storefront.whatsapp') — itu nomor kontak publik di
    | storefront (header/footer situs), di luar cakupan perubahan ini; nomor
    | di sini KHUSUS dipakai di dalam template email.
    |
    | Format: kode negara tanpa '+' atau '0' di depan (62xxxxxxxxxx), sesuai
    | yang disyaratkan format URL wa.me.
    */
    'whatsapp_number' => env('MAIL_WHATSAPP_NUMBER') ?: '6285781256701',
];
