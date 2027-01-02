<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile Protection (Non-Checkout Public Auth Forms)
    |--------------------------------------------------------------------------
    |
    | Turnstile hanya dipasang pada form autentikasi publik yang rawan spam /
    | brute-force (/masuk, /daftar, /lupa-password, /admin/login).
    | WAJIB DIKECUALIKAN dari checkout, pembayaran, invoice, webhook, dan H2H.
    |
    */
    'enabled' => (bool) env('TURNSTILE_ENABLED', false),

    'site_key' => trim((string) env('TURNSTILE_SITE_KEY', '')),

    'secret_key' => trim((string) env('TURNSTILE_SECRET_KEY', '')),

    // Daftar hostname frontend yang diizinkan pada respons siteverify (dipisah koma).
    // Di production hanya boleh berisi domain produksi (mis. aligo.id,www.aligo.id).
    'expected_hostnames' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('TURNSTILE_HOSTNAMES', ''))
    ))),

    'verify_url' => (string) env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),

    'timeout' => max(2, (int) env('TURNSTILE_TIMEOUT', 5)),
];
