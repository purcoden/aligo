<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Penjadwalan
|--------------------------------------------------------------------------
|
| Satu entri cron di server memanggil `schedule:run` tiap menit; pembagian
| waktunya diatur di bawah ini, bukan di crontab. Lihat docs/PANDUAN-CRONJOB.md.
|
| Semua perintah di sini aman dijalankan berulang dan aman tumpang tindih
| jadwalnya: yang mengubah status transaksi semuanya lewat
| TransactionUpdater/PaymentService yang mengunci baris dan menolak status
| mundur. withoutOverlapping() tetap dipasang supaya jalan yang lambat
| (katalog ribuan layanan, polling ratusan transaksi) tidak menumpuk proses.
|
*/

// Katalog: harga dan stok berubah sepanjang hari.
Schedule::command('vipayment:sync-services')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();

// Jaring pengaman STATUS PESANAN di sisi provider: callback VIP Reseller yang
// hilang atau mendahului response order tidak boleh membuat pesanan
// menggantung selamanya. Ini juga titik yang memicu email hasil akhir berikut
// catatan provider — lihat TransactionUpdater::notifyFinalStatus().
Schedule::command('vipayment:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->runInBackground();

// Jaring pengaman STATUS PEMBAYARAN di sisi gateway. Perintahnya sudah ada
// sejak lama tetapi belum pernah dijadwalkan: selama itu, notifikasi Midtrans
// yang gagal sampai (server mati, URL notifikasi berubah) tidak punya
// pemulihan otomatis sama sekali. Jedanya 5 menit seperti reconcile provider —
// keduanya ringan karena hanya menyentuh transaksi yang belum final.
Schedule::command('midtrans:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->runInBackground();

// Transfer manual tidak punya expiry dari gateway mana pun; tanpa ini pesanan
// yang ditinggal pelanggan berstatus "menunggu pembayaran" selamanya.
// Cukup tiap 15 menit: batas waktunya dihitung dalam jam (default 24 jam),
// jadi presisi menit tidak ada gunanya.
Schedule::command('payments:expire-unpaid')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Sitemap/robots publik (public/sitemap.xml, public/robots.txt) sebelumnya
// hanya diperbarui manual lewat menu Config > SEO — produk/artikel baru
// tidak otomatis masuk sitemap sampai admin ingat generate ulang. Harian
// cukup, bukan data time-sensitive. Lihat App\Services\Seo\SitemapGenerator.
Schedule::command('seo:generate')
    ->daily()
    ->withoutOverlapping(10)
    ->runInBackground();

// Antrean email. QUEUE_CONNECTION=database, jadi Mailable yang di-queue tidak
// terkirim tanpa worker. `queue:work --stop-when-empty` dipakai alih-alih
// worker daemon karena shared hosting tidak menyediakan supervisor; satu
// proses jalan, menghabiskan antrean, lalu mati.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=240')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();
