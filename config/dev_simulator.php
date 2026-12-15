<?php

/*
|--------------------------------------------------------------------------
| FAVOR Development Simulator (Strict Non-Production Isolation)
|--------------------------------------------------------------------------
|
| Mengizinkan pengujian alur internal (cek nickname, checkout Tripay,
| fulfillment VIPayment, dan upload media lokal) tanpa kredensial API
| eksternal selama tahap development.
|
| ATURAN KEAMANAN KERAS:
|   - App\Support\DevSimulator::isActive() SELALU mengembalikan FALSE bila
|     app()->isProduction() bernilai true, apa pun isi env-nya.
|   - Bila kredensial asli (VIPAYMENT_API_KEY / TRIPAY_API_KEY / R2_PUBLIC_BUCKET)
|     sudah terisi, adapter SELALU memakai integrasi asli, bukan simulator.
*/

return [

    'enabled' => (bool) env('FAVOR_DEV_SIMULATOR', false),

    'services' => [
        'vipayment' => (bool) env('FAVOR_DEV_SIM_VIPAYMENT', true),
        'tripay'    => (bool) env('FAVOR_DEV_SIM_TRIPAY', true),
        'storage'   => (bool) env('FAVOR_DEV_SIM_STORAGE', true),
    ],

];
