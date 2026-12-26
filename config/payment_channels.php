<?php

/*
|--------------------------------------------------------------------------
| Katalog Kanal Pembayaran
|--------------------------------------------------------------------------
|
| Struktur kanal yang ditawarkan ke pelanggan dan pemetaannya ke kode
| channel Duitku ('duitku' => kode `paymentMethod` pada inquiry — string,
| atau daftar kandidat kode: yang pertama AKTIF di akun merchant dipakai). Biaya
| layanan & minimal transaksi ada di tabel payment_settings (bisa diubah
| admin tanpa deploy).
|
| Metode dengan 'duitku' hanya tampil bila kodenya AKTIF di akun merchant
| (lihat App\Services\Duitku\DuitkuClient::activeChannelCodes()) — channel
| yang belum diaktifkan tersembunyi otomatis, tidak menghasilkan checkout gagal.
*/

return [

    'groups' => [

        'virtual_account' => [
            'label'        => 'Virtual Account',
            'settings_key' => 'va_cstore',
            'methods'      => [
                'bca'         => ['label' => 'BCA Virtual Account', 'logo' => 'bca-va.webp', 'duitku' => 'BC'],
                'bni'         => ['label' => 'BNI Virtual Account', 'logo' => 'bni-va.webp', 'duitku' => 'I1'],
                'bri'         => ['label' => 'BRI Virtual Account', 'logo' => 'bri-va.webp', 'duitku' => 'BR'],
                'mandiri'     => ['label' => 'Mandiri Virtual Account', 'logo' => 'mandiri-va.webp', 'duitku' => 'M2'],
                'permata'     => ['label' => 'Permata Virtual Account', 'logo' => 'permata-va.webp', 'duitku' => 'BT'],
                'cimb'        => ['label' => 'CIMB Niaga Virtual Account', 'logo' => 'cimb-niaga-va.webp', 'duitku' => 'B1'],
                'maybank'     => ['label' => 'Maybank Virtual Account', 'logo' => 'maybank-va.webp', 'duitku' => 'VA'],
                'bsi'         => ['label' => 'BSI Virtual Account', 'logo' => 'bsi-va.webp', 'duitku' => 'BV'],
                'danamon'     => ['label' => 'Danamon Virtual Account', 'logo' => 'danamon-va.webp', 'duitku' => 'DM'],
                'artha_graha' => ['label' => 'Bank Artha Graha Virtual Account', 'logo' => 'artha-graha-va.webp', 'duitku' => 'AG'],
                'sampoerna'   => ['label' => 'Bank Sahabat Sampoerna Virtual Account', 'logo' => 'sampoerna-va.webp', 'duitku' => 'S1'],
                'bnc'         => ['label' => 'Bank Neo Commerce (BNC) Virtual Account', 'logo' => 'bank-neo-va.webp', 'duitku' => 'NC'],
                'atm_bersama' => ['label' => 'ATM Bersama Virtual Account', 'logo' => 'atm-bersama-va.webp', 'duitku' => 'A1'],
            ],
        ],

        'cstore' => [
            'label'        => 'Gerai Retail',
            'settings_key' => 'va_cstore',
            'methods'      => [
                'alfamart'  => ['label' => 'Alfamart / Pegadaian / Pos Indonesia', 'logo' => 'retail-ft.webp', 'duitku' => 'FT'],
                'indomaret' => ['label' => 'Indomaret', 'logo' => 'indomaret.webp', 'duitku' => 'IR'],
            ],
        ],

        'qris' => [
            'label'        => 'QRIS',
            'settings_key' => 'qris',
            'methods'      => [
                'qris' => ['label' => 'QRIS (semua e-wallet & m-banking)', 'logo' => 'qris.webp', 'duitku' => ['SP', 'NQ', 'GQ', 'SQ']],
            ],
        ],

        'ewallet' => [
            'label'        => 'E-Wallet',
            'settings_key' => 'ewallet',
            'methods'      => [
                'ovo'       => ['label' => 'OVO', 'logo' => 'ovo.webp', 'duitku' => 'OV'],
                'dana'      => ['label' => 'DANA', 'logo' => 'dana.webp', 'duitku' => 'DA'],
                'shopeepay' => ['label' => 'ShopeePay', 'logo' => 'shopeepay.webp', 'duitku' => 'SA'],
                'linkaja'   => ['label' => 'LinkAja', 'logo' => 'linkaja.webp', 'duitku' => 'LA'],
            ],
        ],

        /*
        | QRIS MANUAL — QR statis milik merchant. Tanpa gateway: pelunasan
        | diverifikasi admin dari bukti bayar yang diunggah pelanggan.
        */
        'qris_manual' => [
            'label'        => 'QRIS Manual',
            'settings_key' => 'qris_manual',
            'methods'      => [
                'qris_manual' => ['label' => '', 'logo' => 'qris.webp'],
            ],
        ],

        // Tanpa gateway — lihat PaymentService.
        'manual_transfer' => [
            'label'        => 'Transfer Manual',
            'settings_key' => null,
            'methods'      => [], // diisi dinamis dari ManualTransferAccount aktif
        ],
    ],

    /*
    | Dipetakan dari bank_code milik ManualTransferAccount ke aset logo.
    | 'bca'/'bni' pakai varian *-manual.webp (tanpa tulisan "Virtual
    | Account", 2026-09-28) khusus konteks Transfer Manual — beda dari
    | bca-va.webp/bni-va.webp yang tetap dipakai VA otomatis Duitku
    | (lihat groups.virtual_account.methods di atas, array terpisah).
    */
    'bank_logos' => [
        'bca'      => 'bca-manual.webp',
        'blu'      => 'blu-bca.svg',
        'bni'      => 'bni-manual.webp',
        'bri'      => 'bri-va.webp',
        'mandiri'  => 'mandiri-va.webp',
        'permata'  => 'permata-va.webp',
        'cimb'     => 'cimb-niaga-va.webp',
        'bsi'      => 'bsi-va.webp',
        'danamon'  => 'danamon-va.webp',
        'btn'      => 'btn-va.webp',
        'ocbc'     => 'ocbc-va.webp',
        'seabank'  => 'seabank-va.webp',
        'jago'     => 'jago-va.webp',
        'other'    => 'bca-va.webp',
    ],

];
