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
        'queue-worker'     => (int) env('OPS_STALE_QUEUE_MINUTES', 20),
    ],

    /* Lunas tanpa hasil pengiriman lebih lama dari ini dianggap tertahan. */
    'paid_unfulfilled_minutes' => (int) env('OPS_PAID_UNFULFILLED_MINUTES', 30),

    /* Jeda minimal antar email watchdog untuk masalah yang sama (jam). */
    'alert_interval_hours' => (int) env('OPS_ALERT_INTERVAL_HOURS', 6),

];
