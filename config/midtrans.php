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

    /*
    | Masa tenggang unggah bukti untuk pembayaran manual yang SUDAH kedaluwarsa
    | (PaymentService::submitManualTransferProof()). Pelanggan yang terlanjur
    | transfer/scan QR setelah batas waktu masih boleh mengirim bukti dalam
    | jendela ini; pesanan masuk "menunggu verifikasi" dengan penanda
    | pembayaran terlambat dan TETAP wajib disetujui admin — tidak pernah
    | otomatis lunas. Kode unik tidak dipasang ulang. 0 = tanpa masa tenggang.
    | Default 2 jam.
    */
    'manual_late_proof_grace_minutes' => (int) env('MANUAL_LATE_PROOF_GRACE_MINUTES', 120),

    /*
    | Batas atas kode unik nominal (App\Services\Midtrans\PaymentService::
    | chargeManualWithUniqueCode()) untuk Transfer Manual & QRIS Manual —
    | ditambahkan ke payment_amount supaya tiap transaksi aktif punya
    | nominal beda, memudahkan admin mencocokkan mutasi. Default 1-999
    | (maksimal ~11% dari harga produk termurah di katalog) supaya tetap
    | proporsional, bukan angka besar yang bikin bingung pelanggan.
    */
    'manual_unique_code_max' => (int) env('MANUAL_UNIQUE_CODE_MAX', 999),

];
