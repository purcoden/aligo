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
| waktunya diatur di bawah ini, bukan di crontab.
|
| Semua perintah di sini aman dijalankan berulang dan aman tumpang tindih
| jadwalnya: yang mengubah status transaksi semuanya lewat
| TransactionUpdater/PaymentService yang mengunci baris dan menolak status
| mundur. withoutOverlapping() tetap dipasang supaya jalan yang lambat
| (katalog ribuan layanan, polling ratusan transaksi) tidak menumpuk proses.
| Yang bisa MEMBUAT ORDER ke provider hanya `vipayment:reconcile --only=paid`.
|
*/

// VIPayment DINONAKTIFKAN (Digiflazz satu-satunya provider operasional): seluruh jadwal
// VIP Reseller (katalog, stok, rekonsiliasi) hanya terdaftar bila VIPAYMENT_ENABLED=true.
if (config('vipayment.enabled')) {
    // Katalog: harga dan stok berubah sepanjang hari.
    Schedule::command('vipayment:sync-services')
        ->hourly()
        ->withoutOverlapping(10)
        ->runInBackground();

    // Stok game berstok (akun premium, voucher) disegarkan bergilir; checkout tetap
    // mengecek stok langsung ke provider (OrderService::assertStock).
    Schedule::command('vipayment:sync-stock')
        ->everyMinute()
        ->withoutOverlapping(5)
        ->runInBackground();

    // Jaring pengaman STATUS PESANAN di sisi provider: callback VIP Reseller yang
    // hilang atau mendahului response order tidak boleh membuat pesanan
    // menggantung selamanya. Ini juga titik yang memicu email hasil akhir berikut
    // catatan provider — lihat TransactionUpdater::notifyFinalStatus().
    //
    // DIPISAH dari penerusan pesanan lunas karena profil risikonya beda: `orphans`
    // dan `status` HANYA membaca dari provider (tidak pernah membuat order) jadi
    // aman tiap 2 menit; webhook tetap jalur utamanya. Beban ke provider dijaga
    // tingkat umur transaksi + budget waktu di Reconciler::pollOpenTransactions().
    // Mutex 10 menit: satu jalan dibatasi budget ~90 dtk (+ satu panggilan yang
    // sedang berjalan), jadi mutex tidak kedaluwarsa di tengah jalan yang wajar.
    Schedule::command('vipayment:reconcile --only=orphans,status')
        ->everyTwoMinutes()
        ->withoutOverlapping(10)
        ->runInBackground();

    // Satu-satunya jadwal yang BISA membuat order baru ke provider (fulfill pesanan
    // lunas yang belum terkirim). Sengaja tetap 5 menit dan konservatif: state
    // ambigu tidak pernah dikirim ulang, `sending` dalam jendela 300 dtk dilewati.
    Schedule::command('vipayment:reconcile --only=paid')
        ->everyFiveMinutes()
        ->withoutOverlapping(10)
        ->runInBackground();

}

// Digiflazz: pengiriman pesanan lunas yang tertahan + cek status (ref_id yang sama),
// serta sinkronisasi katalog berkala (1x/jam, menghormati batas 1x/5 menit Digiflazz).
// Hanya terdaftar bila fulfillment dibuka (DIGIFLAZZ_FULFILLMENT_ENABLED=true).
if (config('digiflazz.fulfillment_enabled')) {
    Schedule::command('digiflazz:reconcile')
        ->everyTwoMinutes()
        ->withoutOverlapping(10)
        ->runInBackground();

    if (config('digiflazz.auto_recovery_enabled', true)) {
        Schedule::command('digiflazz:recover-balance')
            ->everyTwoMinutes()
            ->withoutOverlapping(10)
            ->runInBackground();
    }

    Schedule::command('digiflazz:sync-catalog --apply')
        ->hourly()
        ->withoutOverlapping(15)
        ->runInBackground();

    // Retry otomatis aman bila sync jam sebelumnya gagal (RC 83/cooldown/overlap/jaringan).
    // Saat normal tanpa kegagalan, perintah ini hanya mengecek 1 cache key lalu exit <5ms.
    Schedule::command('digiflazz:sync-catalog --apply --if-retry-due')
        ->everyFiveMinutes()
        ->withoutOverlapping(10)
        ->runInBackground();
}

// Jaring pengaman STATUS PEMBAYARAN Duitku: callback yang hilang dipulihkan
// lewat POST /transactionStatus. Hanya dijadwalkan bila kredensial Duitku diisi.
if (filled(config('duitku.merchant_code')) && filled(config('duitku.api_key'))) {
    Schedule::command('duitku:reconcile')
        ->everyTwoMinutes()
        ->withoutOverlapping(10)
        ->runInBackground();
}

// Transfer manual tidak punya expiry dari gateway mana pun; tanpa ini pesanan
// yang ditinggal pelanggan berstatus "menunggu pembayaran" selamanya.
// Cukup tiap 15 menit: batas waktunya dihitung dalam jam (default 24 jam),
// jadi presisi menit tidak ada gunanya.
Schedule::command('payments:expire-unpaid')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Sitemap/robots publik (public/sitemap.xml, public/robots.txt) dibangun dari
// App\Services\Seo\SitemapGenerator — satu-satunya sumber; berkas adalah keluaran.
// - Tiap menit: hanya jalan bila admin/sinkronisasi mengubah status produk atau
//   artikel (penanda dari SitemapSourceObserver), jadi perubahan terlihat < 1 menit.
// - Tiap jam: bangun penuh sebagai jaring pengaman (update massal tanpa event model,
//   artikel terjadwal yang tanggal terbitnya baru lewat). Berkas hanya ditulis ulang
//   bila isinya berbeda.
Schedule::command('seo:generate --if-dirty')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('seo:generate')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();

// Queue worker dijalankan sebagai daemon tunggal oleh systemd (`favor-queue.service`),
// bukan dari scheduler, agar tidak ada proses worker duplikat. Heartbeat::QUEUE_WORKER
// dicatat berkala dari loop daemon worker melalui Queue::looping() di AppServiceProvider.

// Pemantau jaring pengaman: denyut reconcile/antrean dan pesanan lunas yang
// tertahan. Hanya membaca dan memberi tahu admin (lihat OpsWatchdogCommand).
Schedule::command('ops:watchdog')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Registrasi: daftar domain disposable (paket propaganistas/laravel-disposable-email)
// diperbarui harian; penyaringan tetap aman bila gagal (daftar cadangan di
// config/registration.php). Pembersihan akun belum terverifikasi hanya menyentuh akun
// yang dibuat setelah REGISTRATION_OTP_SINCE (kosong = tidak menghapus apa pun).
Schedule::command('disposable:update')
    ->dailyAt('03:10')
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('customers:purge-unverified')
    ->dailyAt('03:30')
    ->withoutOverlapping(10)
    ->runInBackground();

// Promosi otomatis komisi affiliate yang telah melewati masa tunggu (holding period 24 jam)
// dari Pending menjadi Saldo Tersedia tanpa bergantung pada pengguna membuka halaman.
Schedule::command('affiliate:clear-commissions')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Retensi log teknis non-finansial (>180 hari): provider_webhook_logs, catalog_sync_runs,
// activity_logs. Histori transaksi, callback pembayaran, voucher, dan komisi tidak disentuh.
Schedule::command('ops:prune-technical-logs --days=180')
    ->weeklyOn(0, '04:00')
    ->withoutOverlapping(15)
    ->runInBackground();

// Pembaruan kurs acuan mata uang internasional harian (MYR, THB, SGD, JPY, KRW).
// Jika sumber gagal atau nilai di luar sanity bounds, kurs valid terakhir tetap dipakai.
Schedule::command('fx:refresh-rates')
    ->dailyAt('10:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(10)
    ->runInBackground();
