<?php

/*
|--------------------------------------------------------------------------
| Katalog Kanal Pembayaran
|--------------------------------------------------------------------------
|
| Sumber kebenaran untuk kanal apa saja yang ditawarkan ke pelanggan dan
| bagaimana masing-masing dipetakan ke parameter Core API Midtrans (bukan
| Snap — lihat catatan di App\Services\Midtrans\PaymentService). Biaya
| layanan & minimal transaksi TIDAK ada di sini — itu di tabel
| payment_settings (App\Models\PaymentSetting) karena harus bisa diubah
| admin tanpa deploy ulang. File ini murni struktur kanal yang statis.
|
| 'midtrans' per sub-metode:
|   - payment_type : nilai payment_type pada request charge Core API
|   - bank          : untuk payment_type=bank_transfer, isi bank_transfer.bank
|                      (bca|bni|bri) — dokumentasi Midtrans membatasi hanya
|                      3 bank ini untuk bank_transfer biasa
|   - store         : untuk payment_type=cstore, isi cstore.store
|   - acquirer      : untuk payment_type=qris, isi qris.acquirer (opsional)
|
| Permata & Mandiri tidak memakai bank_transfer.bank — Permata charge
| langsung dengan payment_type "permata", Mandiri lewat payment_type
| "echannel" (Mandiri Bill Payment, respons bill_key/biller_code). Karena
| itu keduanya ditandai 'payment_type' masing-masing, bukan 'bank'.
|
| group: virtual_account & cstore digabung aturan bisnisnya (minimal +
| biaya flat sama — lihat PaymentSetting::va_cstore_*), tapi tetap dua
| 'group' terpisah di sini karena keduanya kanal yang berbeda secara UX
| (nomor VA vs kode bayar toko).
*/

return [

    'groups' => [

        'virtual_account' => [
            'label'        => 'Virtual Account',
            'settings_key' => 'va_cstore',
            'methods'      => [
                'bca'     => ['label' => 'BCA Virtual Account', 'logo' => 'bca-va.webp', 'midtrans' => ['payment_type' => 'bank_transfer', 'bank' => 'bca']],
                'bni'     => ['label' => 'BNI Virtual Account', 'logo' => 'bni-va.webp', 'midtrans' => ['payment_type' => 'bank_transfer', 'bank' => 'bni']],
                'bri'     => ['label' => 'BRI Virtual Account', 'logo' => 'bri-va.webp', 'midtrans' => ['payment_type' => 'bank_transfer', 'bank' => 'bri']],
                'permata' => ['label' => 'Permata Virtual Account', 'logo' => 'permata-va.webp', 'midtrans' => ['payment_type' => 'permata']],
                'mandiri' => ['label' => 'Mandiri Bill Payment', 'logo' => 'mandiri-va.webp', 'midtrans' => ['payment_type' => 'echannel']],
            ],
        ],

        'cstore' => [
            'label'        => 'Gerai Retail',
            'settings_key' => 'va_cstore',
            'methods'      => [
                'alfamart' => ['label' => 'Alfamart', 'logo' => 'alfamart.webp', 'midtrans' => ['payment_type' => 'cstore', 'store' => 'alfamart']],
                'indomaret' => ['label' => 'Indomaret', 'logo' => 'indomaret.webp', 'midtrans' => ['payment_type' => 'cstore', 'store' => 'indomaret']],
            ],
        ],

        'qris' => [
            'label'        => 'QRIS',
            'settings_key' => 'qris',
            'methods'      => [
                'qris' => ['label' => 'QRIS (semua e-wallet & m-banking)', 'logo' => 'qris.webp', 'midtrans' => ['payment_type' => 'qris']],
            ],
        ],

        'ewallet' => [
            'label'        => 'E-Wallet',
            'settings_key' => 'ewallet',
            'methods'      => [
                'gopay'     => ['label' => 'GoPay', 'logo' => 'gopay.webp', 'midtrans' => ['payment_type' => 'gopay']],
                'shopeepay' => ['label' => 'ShopeePay', 'logo' => 'shopeepay.webp', 'midtrans' => ['payment_type' => 'shopeepay']],
            ],
        ],

        /*
        | QRIS MANUAL — QR statis milik merchant sendiri (lihat menu admin
        | Config > Biaya Layanan). Tidak ada 'midtrans': tidak ada charge ke
        | gateway sama sekali, QR-nya sama untuk semua transaksi dan
        | pelunasannya diverifikasi admin dari bukti bayar yang diunggah
        | pelanggan — persis alur transfer manual, hanya medianya QR.
        |
        | Sengaja grup terpisah dari 'qris' (QRIS dinamis Midtrans): biaya,
        | minimal transaksi, dan ketersediaannya berdiri sendiri, dan
        | pelanggan harus bisa melihat keduanya berdampingan.
        */
        'qris_manual' => [
            'label'        => 'QRIS',
            'settings_key' => 'qris_manual',
            'methods'      => [
                'qris_manual' => ['label' => 'QRIS — Scan & Kirim Bukti', 'logo' => 'qris.webp'],
            ],
        ],

        // Tidak ada 'midtrans' — sengaja tanpa gateway, lihat PaymentService.
        'manual_transfer' => [
            'label'        => 'Transfer Manual',
            'settings_key' => null,
            'methods'      => [], // diisi dinamis dari ManualTransferAccount aktif
        ],

        /*
        | Kartu kredit BEDA dari kanal lain: tidak dicharge langsung dengan
        | payment_type tetap seperti VA/QRIS. Alurnya nomor kartu di-tokenize
        | di BROWSER lewat midtrans-new-3ds.min.js (lihat purchase-panel.js
        | getCreditCardToken()), baru token_id-nya dikirim ke server untuk
        | di-charge (lihat PaymentService::charge()) — nomor kartu asli TIDAK
        | PERNAH menyentuh server ALIGO. Hasil charge biasanya berisi
        | redirect_url untuk verifikasi 3DS yang wajib diselesaikan pelanggan
        | sebelum transaksi dianggap sah.
        */
        'credit_card' => [
            'label'        => 'Kartu Kredit/Debit',
            'settings_key' => 'credit_card',
            'methods'      => [
                'credit_card' => ['label' => 'Visa / Mastercard / JCB', 'logo' => 'credit-card.svg', 'midtrans' => ['payment_type' => 'credit_card']],
            ],
        ],
    ],

    /*
    | Dipetakan dari bank_code milik ManualTransferAccount ke aset logo yang
    | sama dengan kanal VA otomatis di atas — 'other' dipakai bila bank
    | admin tidak ada di daftar (tidak menghalangi penambahan rekening).
    */
    'bank_logos' => [
        'bca'      => 'bca-va.webp',
        'bni'      => 'bni-va.webp',
        'bri'      => 'bri-va.webp',
        'mandiri'  => 'mandiri-va.webp',
        'permata'  => 'permata-va.webp',
        'cimb'     => 'cimb-niaga-va.webp',
        'bsi'      => 'bsi-va.png',
        'danamon'  => 'danamon-va.webp',
        'btn'      => 'btn-va.png',
        'ocbc'     => 'ocbc-va.png',
        'other'    => 'bca-va.webp',
    ],

];
