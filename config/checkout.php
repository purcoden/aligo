<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Checkout Unpaid / Pending Invoice Velocity Guard
    |--------------------------------------------------------------------------
    | Membatasi pembuatan invoice unpaid/pending berulang dalam jendela waktu
    | singkat (berbasis Redis / cache store aktif) per IP, perangkat, dan
    | kombinasi target + IP untuk mencegah spam tagihan ke payment gateway.
    */
    'velocity' => [
        'enabled'       => (bool) env('CHECKOUT_VELOCITY_ENABLED', true),
        'ttl_seconds'   => max(60, (int) env('CHECKOUT_VELOCITY_TTL_SECONDS', 900)), // 15 menit
        'ip_max'        => max(1, (int) env('CHECKOUT_VELOCITY_IP_MAX', 8)),
        'device_max'    => max(1, (int) env('CHECKOUT_VELOCITY_DEVICE_MAX', 8)),
        'target_ip_max' => max(1, (int) env('CHECKOUT_VELOCITY_TARGET_IP_MAX', 5)),
    ],
];
