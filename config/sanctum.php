<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sanctum Guards
    |--------------------------------------------------------------------------
    |
    | Default Sanctum ships with 'guard' => ['web']. Di Aligo, guard 'web'
    | adalah sesi ADMIN panel (App\Models\User) — bukan pelanggan storefront.
    | Karena Sanctum mengecek guard stateful ini SEBELUM Bearer token
    | (Laravel\Sanctum\Guard::__invoke()), admin yang sedang login (guard
    | 'web' aktif via cookie sesi) ikut ter-resolve sebagai
    | auth('sanctum')->user() pada request storefront/API — termasuk
    | /checkout, yang menulis hasilnya sebagai vip_transactions.customer_id.
    | Karena 'id' itu sebenarnya users.id, foreign key ke customers.id gagal.
    |
    | Satu-satunya key yang di-override di file ini: ganti guard stateful
    | yang dicek dari 'web' (admin) ke 'customer' (App\Models\Customer,
    | lihat config/auth.php). Semua key config Sanctum lain (stateful,
    | expiration, token_prefix, middleware, dst) TETAP memakai default
    | package — file ini sengaja hanya berisi satu key, sisanya di-merge
    | otomatis oleh SanctumServiceProvider::register() (mergeConfigFrom).
    |
    | Bearer token Customer tidak terpengaruh sama sekali: pengecekan token
    | di Laravel\Sanctum\Guard::__invoke() berjalan SETELAH loop guard
    | stateful ini, sebagai jalur terpisah.
    |
    */

    'guard' => ['customer'],

];
