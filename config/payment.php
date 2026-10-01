<?php

/*
| Aturan pembayaran manual (transfer bank & QRIS statis) — tidak lewat
| gateway mana pun, jadi tidak ikut config/tripay.php.
*/

return [

    /* Batas waktu unggah bukti transfer manual. Default 24 jam. */
    'manual_transfer_expiry_minutes' => (int) env('MANUAL_TRANSFER_EXPIRY_MINUTES', 1440),

    /* Batas waktu konfirmasi QRIS manual (QR statis merchant). Default 3 jam. */
    'qris_manual_expiry_minutes' => (int) env('QRIS_MANUAL_EXPIRY_MINUTES', 180),

    /*
    | Masa tenggang unggah bukti untuk pembayaran manual yang SUDAH
    | kedaluwarsa. Pesanan masuk "menunggu verifikasi" dengan penanda
    | terlambat dan TETAP wajib disetujui admin. 0 = tanpa masa tenggang.
    */
    'manual_late_proof_grace_minutes' => (int) env('MANUAL_LATE_PROOF_GRACE_MINUTES', 120),

    /*
    | Masa tahan kuota Flash Sale untuk pesanan TRIPAY yang berstatus EXPIRED/FAILED.
    | Notifikasi lunas bisa tiba terlambat setelah Tripay menandai tagihan EXPIRED
    | (mis. settlement bank tertunda), dan PaymentService::apply() menerimanya —
    | uang sudah masuk. Selama masa ini unitnya tidak dilepas ke pembeli lain, jadi
    | pesanan yang hidup lagi tidak membuat kuota terlampaui. EXPIRED dihitung dari
    | payment_expired_at, FAILED dari waktu status berubah. 0 = langsung dilepas.
    | Sesudahnya pelunasan terlambat tetap diterima pada harga yang sudah dibekukan,
    | tetapi ditandai ke admin bila membuat kuota terlampaui (FLASH_QUOTA_EXCEEDED).
    */
    'flash_late_paid_grace_minutes' => (int) env('FLASH_LATE_PAID_GRACE_MINUTES', 120),

    /*
    | Penggantian bukti transfer yang sedang menunggu verifikasi: hanya dalam
    | N menit sejak unggahan terakhir dan maksimal M kali kirim. Sesudahnya
    | bukti terkunci (hubungi admin) supaya tidak bisa ditukar saat diperiksa.
    */
    'proof_replace_window_minutes' => (int) env('PROOF_REPLACE_WINDOW_MINUTES', 30),
    'proof_max_submissions'        => (int) env('PROOF_MAX_SUBMISSIONS', 3),

    /* Batas atas kode unik nominal untuk Transfer Manual & QRIS Manual. */
    'manual_unique_code_max' => (int) env('MANUAL_UNIQUE_CODE_MAX', 999),

];
