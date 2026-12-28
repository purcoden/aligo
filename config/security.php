<?php

return [

    // true = izinkan /admin lewat tunnel publik pada APP_ENV=local (tidak disarankan; akun uji lokal berkredensial publik).
    'allow_public_admin' => (bool) env('FAVOR_ALLOW_PUBLIC_ADMIN', false),

    /*
    | Content-Security-Policy tahap 2 — DIPASANG SEBAGAI Report-Only. Pelanggaran
    | hanya muncul di console browser; tidak ada yang diblokir sampai kebijakan
    | ini dipromosikan (SECURITY_CSP_ENFORCE=true) setelah console bersih di
    | storefront dan panel admin.
    |
    | Kebijakan enforced yang lama (frame-ancestors/base-uri/object-src/
    | form-action) tetap aktif apa adanya di SecurityHeaders.
    */
    'csp_report_only'        => (bool) env('SECURITY_CSP_REPORT_ONLY', true),
    'csp_enforce'            => (bool) env('SECURITY_CSP_ENFORCE', false),
    // Storefront sudah bersih dari inline script tanpa nonce dan inline event handler;
    // aktifkan enforce CSP khusus storefront secara default sementara panel admin
    // tetap Report-Only hingga inline handler legacy admin selesai dibersihkan.
    'csp_enforce_storefront' => (bool) env('SECURITY_CSP_ENFORCE_STOREFRONT', true),

    // Origin tambahan (dipisah koma) untuk img-src, mis. CDN gambar R2.
    // Origin R2_PUBLIC_URL otomatis ikut.
    'csp_extra_img_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_CSP_IMG_ORIGINS', ''))))),

];
