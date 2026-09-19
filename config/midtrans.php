<?php

return [

    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),

    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),

    /*
    | Core API dipanggil langsung lewat HTTP client Laravel, bukan lewat SDK
    | midtrans/midtrans-php. Alasannya sama dengan VipaymentClient: SDK-nya
    | memakai state global statis (Config::$serverKey) yang menyulitkan
    | pengujian, dan tidak memberi kendali atas timeout di jalur uang.
    |
    | TIDAK memakai Snap: kanal pembayaran (VA/cstore/QRIS/e-wallet) dipilih
    | pelanggan di halaman produk SEBELUM tagihan terbit — lihat
    | App\Services\Midtrans\PaymentService — karena setiap grup kanal punya
    | aturan minimal transaksi & biaya layanan sendiri (App\Models\
    | PaymentSetting) yang harus sudah pasti sebelum gross_amount dihitung,
    | bukan dipilih belakangan di dalam popup Midtrans.
    */
    'api_url' => [
        'sandbox'    => 'https://api.sandbox.midtrans.com/v2',
        'production' => 'https://api.midtrans.com/v2',
    ],

    'timeout' => (int) env('MIDTRANS_TIMEOUT', 30),

    /*
    | Masa berlaku tagihan (custom_expiry pada charge). Lewat dari ini
    | Midtrans menolak pembayaran dan status transaksi berubah 'expire' —
    | terdeteksi lewat webhook atau midtrans:reconcile.
    */
    'expiry_minutes' => (int) env('MIDTRANS_EXPIRY_MINUTES', 60),

    /*
    | Batas waktu unggah bukti transfer manual — tidak lewat gateway,
    | jadi tidak ada expiry dari Midtrans untuk kanal ini. Default 24 jam.
    */
    'manual_transfer_expiry_minutes' => (int) env('MANUAL_TRANSFER_EXPIRY_MINUTES', 1440),

    /*
    | Batas waktu konfirmasi QRIS manual (QR statis merchant). Lebih pendek
    | dari transfer bank: memindai QR selesai dalam hitungan menit, tidak
    | perlu menunggu jam kerja bank. Default 3 jam.
    */
    'qris_manual_expiry_minutes' => (int) env('QRIS_MANUAL_EXPIRY_MINUTES', 180),

];
