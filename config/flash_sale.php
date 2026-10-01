<?php

return [

    /*
    | Batas "1 IP = 1 pembelian Flash Sale" per periode Flash Sale. IP yang dipakai
    | adalah $request->ip() — sudah melewati TrustProxies (bootstrap/app.php +
    | config/trustedproxies.php), JADI header X-Forwarded-For / CF-Connecting-IP mentah
    | dari klien tidak pernah dibaca langsung. Di belakang Cloudflare, .env produksi
    | WAJIB TRUSTED_PROXIES=cloudflare,private; bila tidak, ip() berisi IP edge
    | Cloudflare yang dipakai banyak orang sekaligus.
    |
    | Karena itu batas ini TIDAK diberlakukan untuk IP yang berada di rentang
    | proxy/privat (cloudflare + private): kesalahan konfigurasi proxy tidak boleh
    | membuat semua pembeli berbagi satu jatah. Pembelian tetap berjalan seperti
    | biasa dan peringatan dicatat ke log.
    */
    'ip_limit' => [
        'enabled' => (bool) env('FLASH_SALE_IP_LIMIT', true),

        // Hanya untuk tes/dev lokal (127.0.0.1): perlakukan IP privat sebagai klien sungguhan.
        'allow_private' => (bool) env('FLASH_SALE_IP_LIMIT_ALLOW_PRIVATE', false),
    ],

];
