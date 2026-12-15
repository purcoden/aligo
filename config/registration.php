<?php

/*
|--------------------------------------------------------------------------
| Validasi registrasi & verifikasi email (OTP)
|--------------------------------------------------------------------------
|
| Dirancang di docs/audit-validasi-registrasi-2026-10-14.md dan diputuskan di
| docs/keputusan-registrasi-2026-10-14.md. Dokumentasi operasional (pemanasan
| pengiriman, DNS, troubleshooting): docs/OTP-REGISTRASI-OPERASIONAL.md.
|
| KONFIGURASI PRODUCTION YANG BELUM DIKETAHUI (tidak diasumsikan di sini):
|   - MAIL_MAILER/penyedia email transaksional dan kredensialnya
|   - apakah worker antrean berjalan (OTP dikirim SINKRON, tidak diantrekan)
|   - TRUSTED_PROXIES (bila di belakang Cloudflare, isi "cloudflare,private";
|     tanpa itu semua pengunjung tampak berasal dari IP proxy yang sama)
|   - kunci DKIM yang dipakai pengirim sebenarnya
*/

return [

    /*
    | Saklar rilis bertahap. false = alur lama (daftar langsung login) tetapi
    | validasi email & nomor yang baru TETAP berlaku. true = akun baru dan akun
    | lama WAJIB verifikasi OTP sebelum punya sesi login.
    | Aktifkan di production hanya setelah checklist staging selesai
    | (DNS diperiksa dengan `php artisan registration:check-mail-dns`).
    */
    'otp_enabled' => (bool) env('REGISTRATION_OTP_ENABLED', false),

    // Akun dibuat pada/ setelah waktu ini (ISO 8601, mis. 2026-11-01T00:00:00+07:00)
    // yang belum terverifikasi dan tanpa transaksi boleh digantikan/dibersihkan.
    // KOSONG = tidak ada penggantian/pembersihan sama sekali. Akun LAMA (sebelum
    // rilis) tidak pernah disentuh oleh mekanisme ini: mereka cukup verifikasi
    // saat login berikutnya. Isi dengan waktu rilis OTP.
    'otp_since' => env('REGISTRATION_OTP_SINCE'),

    'otp' => [
        'length'        => 6,
        'ttl_minutes'   => 10,
        'max_attempts'  => 5,   // salah per kode, lalu kode hangus

        // Jeda minimum antar kirim untuk kirim ke-2, ke-3, dan seterusnya
        // (detik). Kirim pertama tanpa jeda.
        'cooldown_steps' => [60, 120, 300],

        // Kunci verifikasi akun: N kode hangus karena salah-tebak dalam 1 jam
        // → akun dikunci beberapa menit.
        'lock_after_exhausted' => 5,
        'lock_minutes'         => 30,

        // Batas kirim per alamat email.
        'per_email_hourly' => 5,
        'per_email_daily'  => 10,

        // Batas kirim per akun (cadangan bila email diganti-ganti).
        'per_customer_hourly' => 6,

        // Batas GLOBAL (semua pengguna) — pemanasan reputasi domain pengirim.
        // Naikkan bertahap (lihat docs/OTP-REGISTRASI-OPERASIONAL.md), jangan agresif.
        'global_hourly' => (int) env('REGISTRATION_OTP_GLOBAL_HOURLY', 60),
        'global_daily'  => (int) env('REGISTRATION_OTP_GLOBAL_DAILY', 300),
    ],

    // Batas laju (hit, jendela detik). Kunci memakai IP yang sudah melewati
    // trustProxies, cookie perangkat (pelengkap, mudah dihapus penyerang),
    // dan alamat email/akun.
    'limits' => [
        // Upaya mengirim form daftar (termasuk yang ditolak validasi) — menahan
        // pemindaian email/nomor terdaftar dari pesan "sudah dipakai".
        'register_attempt_ip_hourly'     => 40,
        'register_attempt_device_daily'  => 60,

        'register_ip_hourly'   => 5,
        'register_ip_daily'    => 20,
        'register_device_daily'=> 6,
        'register_email_daily' => 5,
        'register_phone_daily' => 5,

        'verify_ip'            => ['attempts' => 15, 'seconds' => 900],
        'verify_customer'      => ['attempts' => 12, 'seconds' => 900],
        'verify_device'        => ['attempts' => 20, 'seconds' => 900],

        'resend_ip_hourly'     => 10,
        'resend_device_hourly' => 10,

        'login_unverified_ip'  => ['attempts' => 10, 'seconds' => 900],
    ],

    // Akun belum terverifikasi tanpa transaksi dianggap kedaluwarsa setelah N jam
    // (boleh digantikan pendaftar baru) dan dihapus permanen oleh
    // `customers:purge-unverified` setelah N hari.
    'stale_unverified_hours' => 24,
    'purge_unverified_days'  => 3,

    // Sesi "menunggu verifikasi" (pengguna belum punya sesi login).
    'pending_session_minutes' => 120,

    'email' => [
        // hybrid | allowlist | blocklist
        'policy' => env('REGISTRATION_EMAIL_POLICY', 'hybrid'),

        'max_length' => 190,

        // Domain tepercaya: lolos tanpa pemeriksaan MX. Bukan bukti kepemilikan —
        // OTP tetap wajib untuk semua.
        'trusted_domains' => [
            'gmail.com', 'googlemail.com',
            'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'outlook.co.id',
            'yahoo.com', 'yahoo.co.id', 'ymail.com',
            'icloud.com', 'me.com', 'mac.com',
            'proton.me', 'protonmail.com', 'zoho.com',
        ],

        // Override manual (menang atas daftar disposable & kebijakan).
        'always_allow' => [],
        'always_deny'  => [],

        'disposable_check' => true,

        // Cadangan bila daftar paket (`php artisan disposable:update`, dijadwalkan
        // harian) belum diunduh atau gagal diperbarui. Bukan daftar lengkap.
        'fallback_disposable' => [
            'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'sharklasers.com',
            '10minutemail.com', '10minutemail.net', 'tempmail.com', 'temp-mail.org', 'temp-mail.io',
            'yopmail.com', 'yopmail.net', 'trashmail.com', 'getnada.com', 'dispostable.com',
            'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com', 'mohmal.com', 'emailondeck.com',
            'mintemail.com', 'tempail.com', 'moakt.com', 'burnermail.io', 'mailnesia.com',
            'tempr.email', 'discard.email', 'spamgourmet.com', 'mytemp.email', 'emailfake.com',
            'tmpmail.org', 'tmpmail.net', 'inboxkitten.com', 'mailtemp.net', 'harakirimail.com',
        ],

        // Pemeriksaan MX/A untuk domain non-tepercaya. Hasil di-cache; bila
        // resolver DNS server sendiri bermasalah, pemeriksaan dilewati (fail-open).
        'mx_check'          => (bool) env('REGISTRATION_MX_CHECK', true),
        'mx_cache_hours'    => 24,
        'mx_negative_hours' => 1,
        'dns_probe_domain'  => 'gmail.com',
    ],

    'phone' => [
        'region'      => 'ID',
        'mobile_only' => true,

        // Pola nomor palsu (diterapkan pada nomor nasional tanpa awalan negara).
        'max_same_run'     => 6,   // >6 digit identik berurutan ditolak
        'max_sequence_run' => 6,   // >6 digit naik/turun berurutan ditolak
        'min_distinct'     => 4,

        // Nomor contoh/dummy persis (format nasional tanpa 0). Placeholder form
        // memakai 081234567890, jadi pasti ada yang mengirimkannya apa adanya.
        'blocked' => [
            '81234567890', '8123456789', '81234567891', '81111111111', '81212345678',
            '85212345678', '85712345678', '89612345678', '87812345678',
        ],
    ],

    // Pengirim email OTP: fallback ke MAIL_FROM_ADDRESS/MAIL_FROM_NAME bila
    // REGISTRATION_MAIL_FROM kosong di .env (mencegah RfcComplianceException "").
    'mail' => [
        'from_address' => env('REGISTRATION_MAIL_FROM') ?: env('MAIL_FROM_ADDRESS', ''),
        'from_name'    => env('REGISTRATION_MAIL_FROM_NAME') ?: env('MAIL_FROM_NAME', 'FAVOR'),
        'reply_to'     => env('REGISTRATION_MAIL_REPLY_TO') ?: env('MAIL_REPLY_TO_ADDRESS', ''),

        // Pemeriksaan DNS (`registration:check-mail-dns`). Selector DKIM yang
        // dipakai pengirim sebenarnya harus diisi sesuai penyedia.
        'domain'          => env('REGISTRATION_MAIL_DOMAIN', ''),
        'dkim_selectors'  => array_values(array_filter(array_map('trim', explode(',', (string) env('REGISTRATION_DKIM_SELECTORS', 'mail,default'))))),
    ],
];
