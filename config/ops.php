<?php

/*
| Ambang pemantauan ops:watchdog. Semua dalam menit.
|
| Denyut dianggap mati bila lebih tua dari ambangnya: jadwal reconcile
| berjalan tiap 2-5 menit, jadi ambang di bawah sengaja longgar supaya satu
| putaran yang lambat tidak dianggap mati.
*/
return [

    'stale_after_minutes' => [
        'tripay-reconcile' => (int) env('OPS_STALE_TRIPAY_MINUTES', 15),
        'vipayment-paid'   => (int) env('OPS_STALE_VIP_PAID_MINUTES', 20),
        'vipayment-status' => (int) env('OPS_STALE_VIP_STATUS_MINUTES', 15),
        'digiflazz-reconcile' => (int) env('OPS_STALE_DIGIFLAZZ_MINUTES', 15),
        'queue-worker'     => (int) env('OPS_STALE_QUEUE_MINUTES', 20),
    ],

    /* Lunas tanpa hasil pengiriman lebih lama dari ini dianggap tertahan. */
    'paid_unfulfilled_minutes' => (int) env('OPS_PAID_UNFULFILLED_MINUTES', 30),

    /* Jeda minimal antar email watchdog untuk masalah yang sama (jam). */
    // Draft pesanan tanpa tagihan (checkout mati sebelum tagihan terbit) ditutup
    // oleh payments:expire-unpaid setelah selama ini. Minimum 10 menit (jendela checkout < 2 menit).
    'orphan_draft_minutes' => (int) env('OPS_ORPHAN_DRAFT_MINUTES', 30),

    // Bukti transfer yang belum diverifikasi admin lebih lama dari ini (jam) diingatkan lewat ops:watchdog.
    'awaiting_verification_hours' => (int) env('OPS_AWAITING_VERIFICATION_HOURS', 12),

    // ops:watchdog memberi tahu admin bila ada job antrean gagal dalam jendela ini (jam).
    'failed_jobs_window_hours' => (int) env('OPS_FAILED_JOBS_WINDOW_HOURS', 24),

    'alert_interval_hours' => (int) env('OPS_ALERT_INTERVAL_HOURS', 6),

];
