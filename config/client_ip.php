<?php

return [

    /*
    | Identitas klien untuk batas per-IP (seperti pembatasan klaim voucher). IP yang
    | dipakai adalah $request->ip() — sudah melewati TrustProxies (bootstrap/app.php +
    | config/trustedproxies.php), JADI header X-Forwarded-For / CF-Connecting-IP mentah dari klien
    | tidak pernah dibaca langsung. Di belakang Cloudflare, .env produksi WAJIB
    | TRUSTED_PROXIES=cloudflare,private.
    |
    | Batas TIDAK diberlakukan untuk IP di rentang proxy/privat: kesalahan konfigurasi proxy tidak
    | boleh membuat semua pengguna berbagi satu jatah (peringatan dicatat ke log).
    |
    | Env lama FLASH_SALE_IP_LIMIT / FLASH_SALE_IP_LIMIT_ALLOW_PRIVATE tetap dibaca sebagai
    | cadangan agar .env yang sudah ada tidak mengubah perilaku; nama barunya CLIENT_IP_*.
    */
    'enabled' => (bool) env('CLIENT_IP_LIMIT', env('FLASH_SALE_IP_LIMIT', true)),

    // Hanya untuk tes/dev lokal (127.0.0.1): perlakukan IP privat sebagai klien sungguhan.
    'allow_private' => (bool) env('CLIENT_IP_ALLOW_PRIVATE', env('FLASH_SALE_IP_LIMIT_ALLOW_PRIVATE', false)),

];
