<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Katalog: harga dan stok berubah sepanjang hari.
Schedule::command('vipayment:sync-services')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();

// Jaring pengaman transaksi: callback yang hilang atau mendahului response
// order tidak boleh membuat pesanan menggantung selamanya.
Schedule::command('vipayment:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->runInBackground();
