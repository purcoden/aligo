<?php

/*
|--------------------------------------------------------------------------
| Katalog Kanal Pembayaran
|--------------------------------------------------------------------------
|
| Struktur kanal yang ditawarkan ke pelanggan dan pemetaannya ke kode
| channel Tripay ('tripay' => kode `method` pada transaction/create — string,
| atau daftar kandidat kode: yang pertama AKTIF di akun merchant dipakai). Biaya
| layanan & minimal transaksi ada di tabel payment_settings (bisa diubah
| admin tanpa deploy).
|
| Metode dengan 'tripay' hanya tampil bila kodenya AKTIF di akun merchant
| (merchant/payment-channel, lihat App\Services\Tripay\TripayClient::
| activeChannelCodes()) — channel yang belum diaktifkan tersembunyi
| otomatis, tidak menghasilkan checkout gagal.
*/

return [

    'groups' => [

        'virtual_account' => [
            'label'        => 'Virtual Account',
            'settings_key' => 'va_cstore',
            'methods'      => [
                'bca'      => ['label' => 'BCA Virtual Account', 'logo' => 'bca-va.webp', 'tripay' => 'BCAVA', 'duitku' => 'BC'],
                'bni'      => ['label' => 'BNI Virtual Account', 'logo' => 'bni-va.webp', 'tripay' => 'BNIVA', 'duitku' => 'I1'],
                'bri'      => ['label' => 'BRI Virtual Account', 'logo' => 'bri-va.webp', 'tripay' => 'BRIVA', 'duitku' => 'BR'],
                'mandiri'  => ['label' => 'Mandiri Virtual Account', 'logo' => 'mandiri-va.webp', 'tripay' => 'MANDIRIVA', 'duitku' => 'M2'],
                'permata'  => ['label' => 'Permata Virtual Account', 'logo' => 'permata-va.webp', 'tripay' => 'PERMATAVA', 'duitku' => 'BT'],
                'cimb'     => ['label' => 'CIMB Niaga Virtual Account', 'logo' => 'cimb-niaga-va.webp', 'tripay' => 'CIMBVA', 'duitku' => 'B1'],
                'maybank'  => ['label' => 'Maybank Virtual Account', 'logo' => 'maybank-va.webp', 'tripay' => 'MYBVA', 'duitku' => 'VA'],
                'sinarmas' => ['label' => 'Sinarmas Virtual Account', 'logo' => 'sinarmas-va.webp', 'tripay' => 'SMSVA'],
                'muamalat' => ['label' => 'Muamalat Virtual Account', 'logo' => 'muamalat-va.webp', 'tripay' => 'MUAMALATVA'],
                // Audit merchant T52862 (2026-09-30): keempat ini AKTIF di
                // Tripay tapi belum pernah dipetakan di sini ("Tidak dipakai"
                // di tabel channel admin/pengaturan-pembayaran) — storefront
                // diam-diam kehilangan 4 opsi VA yang pelanggan sebenarnya
                // bisa pakai. Kode dikonfirmasi dari tabel channel admin
                // (bukan ditebak dari dokumentasi umum).
                'bsi'       => ['label' => 'BSI Virtual Account', 'logo' => 'bsi-va.webp', 'tripay' => 'BSIVA', 'duitku' => 'BV'],
                'ocbc'      => ['label' => 'OCBC NISP Virtual Account', 'logo' => 'ocbc-va.webp', 'tripay' => 'OCBCVA'],
                'danamon'     => ['label' => 'Danamon Virtual Account', 'logo' => 'danamon-va.webp', 'tripay' => 'DANAMONVA', 'duitku' => 'DM'],
                'otherbank'   => ['label' => 'Other Bank Virtual Account', 'logo' => 'otherbank-va.webp', 'tripay' => 'OTHERBANKVA'],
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
                'alfamart'  => ['label' => 'Alfamart / Pegadaian / Pos Indonesia', 'logo' => 'retail-ft.webp', 'tripay' => 'ALFAMART', 'duitku' => 'FT'],
                'indomaret' => ['label' => 'Indomaret', 'logo' => 'indomaret.webp', 'tripay' => 'INDOMARET', 'duitku' => 'IR'],
                // Sama seperti VA di atas: aktif di Tripay, belum dipetakan.
                'alfamidi'  => ['label' => 'Alfamidi', 'logo' => 'alfamidi.webp', 'tripay' => 'ALFAMIDI'],
            ],
        ],

        'qris' => [
            'label'        => 'QRIS',
            'settings_key' => 'qris',
            'methods'      => [
                /*
                | Tripay punya lebih dari satu produk QRIS dengan kode berbeda
                | ("QRIS by ShopeePay" = QRIS pada dokumentasi; varian lain
                | memakai kode lain). Kode persisnya terlihat di tabel channel
                | halaman Pengaturan Pembayaran — sesuaikan urutan di sini.
                */
                'qris' => ['label' => 'QRIS (semua e-wallet & m-banking)', 'logo' => 'qris.webp', 'tripay' => ['QRIS2', 'QRISC', 'QRIS'], 'duitku' => ['SP', 'NQ', 'GQ', 'SQ']],
            ],
        ],

        /*
        | E-wallet Tripay bertipe REDIRECT: pelanggan diarahkan ke checkout_url
        | / pay_url. Kodenya tidak ada di contoh dokumentasi yang dipakai saat
        | integrasi — bila berbeda di akun merchant, channel ini otomatis
        | tersembunyi (lihat catatan di atas), sesuaikan kodenya di sini.
        */
        'ewallet' => [
            'label'        => 'E-Wallet',
            'settings_key' => 'ewallet',
            'methods'      => [
                'ovo'       => ['label' => 'OVO', 'logo' => 'ovo.webp', 'tripay' => 'OVO', 'duitku' => 'OV'],
                'dana'      => ['label' => 'DANA', 'logo' => 'dana.webp', 'tripay' => 'DANA', 'duitku' => 'DA'],
                'shopeepay' => ['label' => 'ShopeePay', 'logo' => 'shopeepay.webp', 'tripay' => 'SHOPEEPAY', 'duitku' => 'SA'],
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
    | bca-va.webp/bni-va.webp yang tetap dipakai VA otomatis Tripay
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
