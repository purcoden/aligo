<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\VipServiceController;
use App\Http\Controllers\VipTransactionController;
use App\Http\Controllers\ServiceCategoryController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\Store\DashboardController as StoreDashboardController;
use App\Http\Controllers\Store\DashboardOrderController;
use App\Http\Controllers\Store\EmailVerificationController;
use App\Http\Controllers\Webhooks\VipaymentWebhookController;
use App\Http\Controllers\Store\StorefrontController;
use App\Http\Controllers\Store\AuthController as StoreAuthController;
use App\Http\Controllers\Store\PasswordResetController;
use App\Http\Controllers\Store\InvoiceController;
use App\Http\Controllers\Store\PaymentController;
use App\Http\Controllers\Store\PaymentConfirmationController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\ManualTransferAccountController;
use App\Http\Controllers\CatalogFilterController;
use App\Http\Controllers\VoucherController;
use App\Http\Controllers\DigiflazzSyncController;
use App\Http\Controllers\PaymentSettingController;
use App\Http\Controllers\SeoSettingController;

/*
| Dua area di satu domain:
|
|   /            -> storefront (StorefrontController, publik)
|   /admin/*     -> panel admin (semua yang tadinya di root)
|   /admin/login -> login panel, dst — nama route ('login', 'dashboard', ...)
|                   TIDAK berubah, hanya URL fisiknya yang pindah ke /admin/*.
|                   View Blade yang memakai route('login') / route('dashboard')
|                   otomatis mengikuti tanpa perlu disunting satu per satu.
|
| routes/auth.php (Breeze/Fortify bawaan) ikut dibungkus prefix admin di
| bagian bawah file ini — bukan di-require polos di baris terakhir seperti
| sebelumnya.
*/

// ============================================================
// STOREFRONT — publik, root domain
// ============================================================
Route::get('/', [StorefrontController::class, 'home'])->name('storefront.home');

// Indeks pencarian header. Harus didaftarkan SEBELUM /produk/{category:slug}
// bukan karena bentrok URI, tapi supaya jelas keduanya satu paket.
Route::get('/katalog/cari', [StorefrontController::class, 'search'])
    ->name('storefront.search');

// Preferensi negara & mata uang dari Country Selector Navbar (pilihan manual persisten).
Route::post('/preferensi-negara', [StorefrontController::class, 'setCountryPreference'])
    ->middleware('throttle:60,1,storefront-country-pref:')
    ->name('storefront.country.set');

// Binding eksplisit ke kolom slug; binding default {serviceCategory} milik
// panel admin tetap memakai id dan tidak ikut berubah.
// Fallback ->missing() hanya melakukan 301 redirect bila slug yang diminta
// tidak ditemukan di DB dan memiliki pasangan setara yang aktif di storefront.
Route::get('/produk/{category:slug}', [StorefrontController::class, 'product'])
    ->missing(function (\Illuminate\Http\Request $request) {
        $slug = (string) ($request->route()?->originalParameter('category') ?? $request->route('category') ?? '');
        $target = \App\Support\ProductCopy::resolveRedirectTargetSlug($slug);

        return $target !== null
            ? redirect()->route('storefront.product', ['category' => $target], 301)
            : abort(404);
    })
    ->name('storefront.product');

// Cek ID / nickname ke provider. Dibatasi rate-nya karena setiap panggilan
// diteruskan ke VIP Reseller — tanpa batas, form ini jadi alat orang lain
// untuk memakai kuota API kita.
//
// Parameter ketiga `prefix:` pada throttle mengisolasi bucket per endpoint.
// Tanpa prefix, key limiter Laravel hanya `domain|ip`, jadi seluruh route
// berthrottle di file ini berbagi satu bucket per IP dan polling status
// pembayaran bisa memicu 429 di login/reset password. Jangan dihapus.
Route::post('/produk/{category:slug}/cek-id', [StorefrontController::class, 'checkId'])
    ->middleware('throttle:30,1,storefront-check-id:')
    ->name('storefront.check-id');

Route::post('/produk/pln/cek-tagihan', [StorefrontController::class, 'inquirePlnPostpaid'])
    ->middleware('throttle:30,1,storefront-pln-postpaid:')
    ->name('storefront.pln-postpaid-inquiry');

// Halaman publik storefront selain katalog.
// Cek Transaksi — publik, tanpa login. Pencarian dibatasi per IP di dalam
// controller (RateLimiter), bukan di sini, supaya pesan errornya konsisten.
Route::get('/invoices', [InvoiceController::class, 'show'])->name('storefront.invoices');
Route::get('/invoices/cari', [InvoiceController::class, 'search'])->name('storefront.invoices.search');

// Informasi & Berita — publik. /informasi menampilkan daftar lengkap
// (beranda cuma menampilkan beberapa artikel teratas), /informasi/{slug}
// halaman detail SEO-friendly (lihat StorefrontController::articleShow()).
Route::get('/informasi', [StorefrontController::class, 'articles'])->name('storefront.articles.index');
Route::get('/informasi/{article:slug}', [StorefrontController::class, 'articleShow'])->name('storefront.articles.show');

Route::get('/leaderboard', [StorefrontController::class, 'leaderboard'])->name('storefront.leaderboard');

Route::prefix('calculator')->name('storefront.calculator.')->group(function () {
    Route::get('/winrate', [StorefrontController::class, 'winrateCalculator'])->name('winrate');
    Route::get('/magic-wheel', [StorefrontController::class, 'magicWheelCalculator'])->name('magic-wheel');
    Route::get('/zodiac', [StorefrontController::class, 'zodiacCalculator'])->name('zodiac');
});

Route::view('/syarat-ketentuan', 'store.legal.terms')->name('storefront.terms');
Route::view('/kebijakan-privasi', 'store.legal.privacy')->name('storefront.privacy');
Route::view('/faq', 'store.legal.faq')->name('storefront.faq');
Route::view('/refund-policy', 'store.legal.refund')->name('storefront.refund');
Route::view('/kontak', 'store.legal.contact')->name('storefront.contact');
Route::get('/h2h', [StorefrontController::class, 'h2h'])->name('storefront.h2h');
Route::get('/h2h/pricelist', [StorefrontController::class, 'h2hPricelist'])
    ->middleware('throttle:20,1,storefront-h2h-pricelist:')
    ->name('storefront.h2h.pricelist');
Route::get('/referral', [\App\Http\Controllers\Store\AffiliateController::class, 'landing'])->name('storefront.referral');

// Auth session pelanggan — guard 'customer', terpisah dari guard 'web' panel
// admin. 'guest:customer' / 'auth:customer' supaya pelanggan yang sudah
// login tidak bisa membuka /masuk atau /daftar lagi, dan logout hanya bisa
// dipicu oleh pelanggan yang memang sedang login.
Route::middleware('guest:customer')->group(function () {
    Route::get('/masuk', [StoreAuthController::class, 'showLogin'])->name('storefront.login');
    Route::post('/masuk', [StoreAuthController::class, 'login'])
        ->middleware('throttle:15,1,storefront-login:') // per IP; pembatas per akun ada di controller
        ->name('storefront.login.submit');
    Route::get('/daftar', [StoreAuthController::class, 'showRegister'])->name('storefront.register');
    Route::post('/daftar', [StoreAuthController::class, 'register'])
        ->middleware('throttle:10,1,storefront-register:')
        ->name('storefront.register.submit');

    // Lupa kata sandi. Rate limit permintaan link (per IP) ditangani di
    // dalam PasswordResetController; endpoint di sini sengaja TIDAK diberi
    // throttle middleware terpisah supaya pesan errornya konsisten (satu
    // tempat, bukan dua lapis pembatas dengan pesan berbeda).
    // Verifikasi email (OTP). Halaman ini untuk akun yang BELUM punya sesi login
    // (sesi "menunggu verifikasi"); dibuka tidak pernah mengirim kode. Pengiriman dan
    // percobaan dibatasi lagi di EmailOtpService (per akun, email, IP, perangkat, global).
    Route::get('/verifikasi-email', [EmailVerificationController::class, 'show'])->name('storefront.verify-email');
    Route::post('/verifikasi-email', [EmailVerificationController::class, 'verify'])
        ->middleware('throttle:30,1,storefront-otp-verify:')
        ->name('storefront.verify-email.submit');
    Route::post('/verifikasi-email/kirim-ulang', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:10,1,storefront-otp-resend:')
        ->name('storefront.verify-email.resend');
    Route::post('/verifikasi-email/ubah', [EmailVerificationController::class, 'change'])
        ->middleware('throttle:5,1,storefront-otp-change:')
        ->name('storefront.verify-email.change');

    Route::get('/lupa-password', [PasswordResetController::class, 'showRequest'])->name('storefront.password.request');
    Route::post('/lupa-password', [PasswordResetController::class, 'sendResetLink'])->name('storefront.password.email');
    Route::get('/lupa-password/terkirim', [PasswordResetController::class, 'showSent'])->name('storefront.password.sent');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('storefront.password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:10,1,storefront-password-update:')
        ->name('storefront.password.update');
});

// Checkout dari halaman produk. Controllernya sama persis dengan
// /api/v1/checkout; yang berbeda hanya grup middleware — di sini sesi aktif,
// sehingga pesanan pelanggan yang sudah login tertaut ke akunnya.
Route::post('/checkout', [CheckoutController::class, 'store'])
    ->middleware('throttle:20,1,storefront-checkout:')
    ->name('storefront.checkout');

// Pratinjau rincian pembayaran & reservasi kode unik server-side sebelum konfirmasi checkout.
Route::post('/checkout/quote', [CheckoutController::class, 'quote'])
    ->middleware('throttle:60,1,storefront-checkout-quote:')
    ->name('storefront.checkout-quote');

// Pratinjau voucher (validasi + potongan + harga akhir) sebelum pelanggan mengonfirmasi.
Route::post('/voucher/check', \App\Http\Controllers\Store\VoucherCheckController::class)
    ->middleware('throttle:20,1,voucher-check:')
    ->name('storefront.voucher-check');

// Tautan "Lihat hasil" di email: bertanda tangan + kedaluwarsa. Mencatat
// kepemilikan di sesi lalu membuka halaman pesanan (OrderAccess).
Route::get('/pesanan/{transaction:reference}/akses', [PaymentController::class, 'access'])
    ->middleware(['signed', 'throttle:30,1,order-access:'])
    ->name('storefront.order.access');

// Halaman pembayaran per transaksi — instruksi VA/QRIS/e-wallet/cstore atau
// transfer manual, plus polling status. Publik lewat nomor reference (lihat
// catatan keamanan panjang di App\Http\Controllers\Store\PaymentController).
Route::prefix('pembayaran')->name('storefront.payment.')->group(function () {
    Route::get('/selesai', [PaymentController::class, 'finish'])->name('finish');
    Route::get('/gagal', [PaymentController::class, 'failed'])->name('failed');
    Route::get('/{transaction:reference}', [PaymentController::class, 'show'])
        ->middleware('throttle:60,1,payment-show:')
        ->name('show');
    Route::post('/{transaction:reference}/verifikasi', [PaymentController::class, 'verify'])
        ->middleware('throttle:10,1,payment-verify:')
        ->name('verify');
    Route::get('/{transaction:reference}/status', [PaymentController::class, 'status'])
        ->middleware('throttle:120,1,payment-status:')
        ->name('status');
    Route::get('/{transaction:reference}/qris', [PaymentController::class, 'qrisDownload'])
        ->middleware('throttle:20,1,payment-qris:')
        ->name('qris-download');

    // Konfirmasi transfer manual: data pengirim + bukti. Publik (tamu ikut
    // pakai rute ini), dibatasi rate-nya karena menerima unggahan berkas.
    Route::post('/{transaction:reference}/konfirmasi', [PaymentController::class, 'confirm'])
        ->middleware('throttle:10,1,payment-confirm-upload:')
        ->name('confirm');
});

// Pintu masuk "Konfirmasi Pembayaran" dari menu — tamu yang sudah menutup
// tab checkout tidak punya cara lain kembali ke halaman pembayarannya.
// Lihat App\Http\Controllers\Store\PaymentConfirmationController.
Route::get('/konfirmasi-pembayaran', [PaymentConfirmationController::class, 'show'])
    ->name('storefront.payment-confirmation');
Route::post('/konfirmasi-pembayaran', [PaymentConfirmationController::class, 'search'])
    ->middleware('throttle:20,1,payment-confirmation-search:')
    ->name('storefront.payment-confirmation.search');

Route::post('/keluar', [StoreAuthController::class, 'logout'])
    ->middleware('auth:customer')
    ->name('storefront.logout');

// Dashboard PELANGGAN — bukan /admin/dashboard. Nama route diberi prefix
// storefront. supaya tidak bentrok dengan route('dashboard') milik panel
// admin (didaftarkan terpisah di bawah, di dalam grup /admin).
//
// Middleware 'auth.customer' (bukan 'auth:customer' bawaan) — didefinisikan
// di app/Http/Middleware/RedirectCustomersToLogin.php, dialiaskan di
// bootstrap/app.php. auth:customer bawaan mengarahkan tamu ke route('login'),
// yang sudah dipakai panel admin (fisiknya /admin/login); pelanggan yang
// belum masuk akan salah terdampar di halaman login admin kalau memakai itu.
Route::prefix('dashboard')
    ->name('storefront.dashboard.')
    ->middleware('auth.customer')
    ->group(function () {
        Route::get('/', [StoreDashboardController::class, 'index'])->name('index');
        Route::get('/history', [StoreDashboardController::class, 'history'])->name('history');
        Route::get('/history/pulsa-ppob', [StoreDashboardController::class, 'historyPulsaPpob'])->name('history.pulsa');
        Route::get('/history/game-feature', [StoreDashboardController::class, 'historyGameFeature'])->name('history.game');
        Route::get('/mutations', [StoreDashboardController::class, 'mutations'])->name('mutations');
        Route::get('/report', [StoreDashboardController::class, 'report'])->name('report');

        // Program Affiliate / Referral pelanggan (menyatu di dashboard pelanggan).
        Route::get('/affiliate', [\App\Http\Controllers\Store\AffiliateController::class, 'index'])->name('affiliate');
        Route::post('/affiliate/join', [\App\Http\Controllers\Store\AffiliateController::class, 'join'])
            ->middleware('throttle:10,1,dashboard-affiliate-join:')
            ->name('affiliate.join');
        Route::put('/affiliate/payout-info', [\App\Http\Controllers\Store\AffiliateController::class, 'updatePayoutInfo'])
            ->middleware('throttle:15,1,dashboard-affiliate-info:')
            ->name('affiliate.payout-info');
        Route::post('/affiliate/payout', [\App\Http\Controllers\Store\AffiliateController::class, 'requestPayout'])
            ->middleware('throttle:10,1,dashboard-affiliate-payout:')
            ->name('affiliate.payout');

        // Pemesanan dipusatkan di storefront publik; seluruh route lama /dashboard/order*
        // diarahkan aman ke storefront agar dashboard murni menjadi Account Center.
        Route::get('/order', fn () => redirect()->route('storefront.home'))->name('order');
        Route::get('/order/{filterKey}', fn () => redirect()->route('storefront.home'))
            ->where('filterKey', '[a-z0-9\-]+')
            ->name('order.catalog');
        Route::get('/order/{filterKey}/{slug}', fn (string $filterKey, string $slug) => redirect()->route('storefront.product', ['category' => $slug]))
            ->where(['filterKey' => '[a-z0-9\-]+', 'slug' => '[a-z0-9\-]+'])
            ->name('order.product');

        Route::get('/profile', [StoreDashboardController::class, 'profile'])->name('profile');

        // Ganti email: email baru baru berlaku setelah kode OTP ke email BARU benar.
        Route::get('/profile/email', [EmailVerificationController::class, 'showEmailChange'])->name('profile.email');
        Route::post('/profile/email', [EmailVerificationController::class, 'verifyEmailChange'])
            ->middleware('throttle:30,1,dashboard-otp-verify:')
            ->name('profile.email.submit');
        Route::post('/profile/email/kirim-ulang', [EmailVerificationController::class, 'resendEmailChange'])
            ->middleware('throttle:10,1,dashboard-otp-resend:')
            ->name('profile.email.resend');
        Route::post('/profile/email/batal', [EmailVerificationController::class, 'cancelEmailChange'])->middleware('throttle:10,1,dashboard-email-cancel:')->name('profile.email.cancel');
        Route::put('/profile', [StoreDashboardController::class, 'updateProfile'])->middleware('throttle:10,1,dashboard-profile-update:')->name('profile.update');
        Route::put('/password', [StoreDashboardController::class, 'updatePassword'])->middleware('throttle:5,1,dashboard-password-update:')->name('password.update');
    });

// ============================================================
// PANEL ADMIN — dipindah ke /admin, isi tidak diubah dari sebelumnya
// ============================================================
Route::prefix('admin')->group(function () {

    // /admin tanpa apa pun setelahnya tidak cocok rute manapun di bawah
    // (semuanya /admin/dashboard, /admin/login, dst) — tanpa baris ini,
    // /admin polos 404. Diarahkan ke dashboard bila sudah login, ke
    // halaman login bila belum; Route::redirect() TIDAK dipakai karena
    // ia selalu redirect statis tanpa mengecek status auth.
    Route::get('/', function () {
        return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
    });

    Route::middleware(['auth:web', 'auth.session'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('index')->middleware('checkAccess:users,view');
            Route::post('/', [UserController::class, 'store'])->name('store')->middleware('checkAccess:users,create');
            Route::put('/{user}', [UserController::class, 'update'])->name('update')->middleware('checkAccess:users,edit');
            Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy')->middleware('checkAccess:users,delete');
        });

        // --- PROTEKSI MODUL ROLES ---
        Route::prefix('roles')->name('roles.')->whereNumber('id')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index')->middleware('checkAccess:roles,view');
            Route::post('/', [RoleController::class, 'store'])->name('store')->middleware('checkAccess:roles,create');
            Route::get('/{id}/edit_json', [RoleController::class, 'editJson'])->name('edit_json')->middleware('checkAccess:roles,edit');
            Route::put('/{id}', [RoleController::class, 'update'])->name('update')->middleware('checkAccess:roles,edit');
            Route::delete('/bulk-delete', [RoleController::class, 'bulkDestroy'])->name('bulk_destroy')->middleware('checkAccess:roles,delete');
            Route::delete('/{id}', [RoleController::class, 'destroy'])->name('destroy')->middleware('checkAccess:roles,delete');
        });

        // --- MODUL SERVICES (DIGIFLAZZ / VIP RESELLER) ---
        // Tiga katalog (game, prepaid, social) berbagi satu controller & satu slug modul.
        // Rute statis dan /item/* harus di atas /{kind} supaya tidak tertelan wildcard.
        Route::prefix('digiflazz-sync')->name('digiflazz-sync.')->group(function () {
            Route::get('/', [DigiflazzSyncController::class, 'index'])->name('index')->middleware('checkAccess:services,view');
            Route::post('/preview', [DigiflazzSyncController::class, 'preview'])->name('preview')->middleware(['checkAccess:services,create', 'throttle:6,1,digiflazz-sync-preview:']);
            Route::post('/run', [DigiflazzSyncController::class, 'run'])->name('run')->middleware(['checkAccess:services,create', 'throttle:6,1,digiflazz-sync-run:']);
        });

        Route::prefix('services')->name('services.')->group(function () {
            Route::get('/', fn() => redirect()->route('services.index', 'game'))->name('root');
            Route::get('/ping', [VipServiceController::class, 'ping'])->name('ping')->middleware('checkAccess:services,view');

            // Base path polos /admin/services/item, dipakai JS view untuk
            // membangun URL item secara manual (`${item}/${id}/toggle`, dst).
            // Didaftarkan sebagai named route supaya view tidak pernah
            // hardcode '/admin/services/item' sebagai string.
            Route::get('/item', fn() => abort(404))->name('item-base');

            Route::prefix('item')->group(function () {
                Route::get('/{vipService}', [VipServiceController::class, 'show'])->name('show')->middleware('checkAccess:services,view');
                Route::put('/{vipService}', [VipServiceController::class, 'update'])->name('update')->middleware('checkAccess:services,edit');
                Route::patch('/{vipService}/toggle', [VipServiceController::class, 'toggle'])->name('toggle')->middleware('checkAccess:services,edit');

                // Alat bantu sebelum order — dipakai modal pemesanan.
                Route::get('/{vipService}/stock', [VipTransactionController::class, 'stock'])->name('stock')->middleware('checkAccess:transactions,create');
                Route::post('/{vipService}/nickname', [VipTransactionController::class, 'nickname'])->name('nickname')->middleware('checkAccess:transactions,create');
            });

            Route::post('/{kind}/sync', [VipServiceController::class, 'sync'])->name('sync')->middleware(['checkAccess:services,create', 'throttle:6,1,admin-services-sync:']);
            Route::post('/{kind}/bulk-margin', [VipServiceController::class, 'bulkMargin'])->name('bulk-margin')->middleware('checkAccess:services,edit');
            Route::get('/{kind}', [VipServiceController::class, 'index'])->name('index')->middleware('checkAccess:services,view');
        })->whereIn('kind', ['game', 'prepaid', 'social']);

        // --- MODUL KATEGORI LAYANAN ---
        // --- MODUL KATEGORI LAYANAN ---
        Route::prefix('service-categories')
            ->name('service-categories.')
            ->whereIn('kind', ['game', 'prepaid', 'social'])
            ->group(function () {
                Route::get('/', fn() => redirect()->route('service-categories.index', 'game'))->name('root');

                // Base path polos /admin/service-categories/item, dipakai JS view
                // untuk membangun URL item secara manual (`${item}/${id}/toggle`, dst).
                // Didaftarkan sebagai named route supaya view tidak pernah
                // hardcode path dan selalu ikut prefix /admin.
                Route::get('/item', fn() => abort(404))->name('item-base');

                Route::prefix('item')->whereNumber('serviceCategory')->group(function () {
                    Route::get('/{serviceCategory}', [ServiceCategoryController::class, 'show'])->name('show')->middleware('checkAccess:service-categories,view');
                    Route::put('/{serviceCategory}', [ServiceCategoryController::class, 'update'])->name('update')->middleware('checkAccess:service-categories,edit');
                    Route::patch('/{serviceCategory}/toggle', [ServiceCategoryController::class, 'toggle'])->name('toggle')->middleware('checkAccess:service-categories,edit');
                    Route::delete('/{serviceCategory}', [ServiceCategoryController::class, 'destroy'])->name('destroy')->middleware('checkAccess:service-categories,delete');
                });

                Route::post('/{kind}/generate', [ServiceCategoryController::class, 'generate'])->name('generate')->middleware('checkAccess:service-categories,create');
                Route::post('/{kind}', [ServiceCategoryController::class, 'store'])->name('store')->middleware('checkAccess:service-categories,create');
                Route::get('/{kind}', [ServiceCategoryController::class, 'index'])->name('index')->middleware('checkAccess:service-categories,view');
            });

        // --- MODUL BANNER PROMOTION ---
        Route::prefix('banners')->name('banners.')->group(function () {
            Route::get('/', [BannerController::class, 'index'])->name('index')->middleware('checkAccess:banners,view');
            Route::post('/', [BannerController::class, 'store'])->name('store')->middleware('checkAccess:banners,create');
            Route::get('/{banner}', [BannerController::class, 'show'])->name('show')->middleware('checkAccess:banners,view')->whereNumber('banner');
            Route::put('/{banner}', [BannerController::class, 'update'])->name('update')->middleware('checkAccess:banners,edit')->whereNumber('banner');
            Route::patch('/{banner}/toggle', [BannerController::class, 'toggle'])->name('toggle')->middleware('checkAccess:banners,edit')->whereNumber('banner');
            Route::patch('/{banner}/move', [BannerController::class, 'move'])->name('move')->middleware('checkAccess:banners,edit')->whereNumber('banner');
            Route::delete('/{banner}', [BannerController::class, 'destroy'])->name('destroy')->middleware('checkAccess:banners,delete')->whereNumber('banner');
        });

        // --- MODUL INFORMASI & BERITA ---
        Route::prefix('articles')->name('articles.')->group(function () {
            Route::get('/', [ArticleController::class, 'index'])->name('index')->middleware('checkAccess:articles,view');
            Route::post('/', [ArticleController::class, 'store'])->name('store')->middleware('checkAccess:articles,create');
            Route::get('/{article}', [ArticleController::class, 'show'])->name('show')->middleware('checkAccess:articles,view')->whereNumber('article');
            Route::put('/{article}', [ArticleController::class, 'update'])->name('update')->middleware('checkAccess:articles,edit')->whereNumber('article');
            Route::patch('/{article}/toggle', [ArticleController::class, 'toggle'])->name('toggle')->middleware('checkAccess:articles,edit')->whereNumber('article');
            Route::patch('/{article}/move', [ArticleController::class, 'move'])->name('move')->middleware('checkAccess:articles,edit')->whereNumber('article');
            Route::delete('/{article}', [ArticleController::class, 'destroy'])->name('destroy')->middleware('checkAccess:articles,delete')->whereNumber('article');
        });

        // --- MODUL CUSTOMER ---
        Route::prefix('customers')->name('customers.')->whereNumber('customer')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])->name('index')->middleware('checkAccess:customers,view');
            Route::get('/search', [CustomerController::class, 'search'])->name('search')->middleware('checkAccess:transactions,create');
            Route::post('/', [CustomerController::class, 'store'])->name('store')->middleware('checkAccess:customers,create');
            Route::get('/profile', [CustomerController::class, 'profile'])->name('profile')->middleware('checkAccess:customers,view');
            Route::post('/{customer}/link-guest', [CustomerController::class, 'linkGuest'])->name('link-guest')->middleware('checkAccess:customers,edit');
            Route::post('/{customer}/merge', [CustomerController::class, 'merge'])->name('merge')->middleware('checkAccess:customers,delete');
            Route::get('/{customer}', [CustomerController::class, 'show'])->name('show')->middleware('checkAccess:customers,view');
            Route::put('/{customer}', [CustomerController::class, 'update'])->name('update')->middleware('checkAccess:customers,edit');
            Route::patch('/{customer}/toggle', [CustomerController::class, 'toggle'])->name('toggle')->middleware('checkAccess:customers,edit');
            Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy')->middleware('checkAccess:customers,delete');
        });

        // --- MODUL TRANSAKSI ---
        Route::prefix('transactions')->name('transactions.')->group(function () {
            Route::get('/', [VipTransactionController::class, 'index'])->name('index')->middleware('checkAccess:transactions,view');
            // Order manual admin = order tanpa pembayaran pelanggan: butuh izin khusus di atas izin transaksi.
            Route::post('/', [VipTransactionController::class, 'store'])->name('store')->middleware(['checkAccess:transactions,create', 'checkAccess:admin-manual-orders,create']);
            Route::get('/{vipTransaction}', [VipTransactionController::class, 'show'])->name('show')->middleware('checkAccess:transactions,view');
            Route::get('/{vipTransaction}/payment-proof', [VipTransactionController::class, 'paymentProof'])->name('payment-proof')->middleware('checkAccess:transactions,view');
            Route::post('/{vipTransaction}/refresh', [VipTransactionController::class, 'refresh'])->name('refresh')->middleware('checkAccess:transactions,edit');
            Route::post('/{vipTransaction}/retry', [VipTransactionController::class, 'retry'])->name('retry')->middleware('checkAccess:transactions,edit');
            Route::post('/{vipTransaction}/resolve-dispatch', [VipTransactionController::class, 'resolveDispatch'])->name('resolve-dispatch')->middleware('checkAccess:transactions,edit');

            // Verifikasi bukti transfer manual — lihat PaymentService::
            // approveManualTransfer()/rejectManualTransfer().
            Route::post('/{vipTransaction}/verify-payment', [VipTransactionController::class, 'verifyPayment'])->name('verify-payment')->middleware('checkAccess:transactions,edit');
            Route::post('/{vipTransaction}/reject-payment', [VipTransactionController::class, 'rejectPayment'])->name('reject-payment')->middleware('checkAccess:transactions,edit');

            // Cek status ke Duitku bila callback tidak sampai.
            Route::post('/{vipTransaction}/sync-payment', [VipTransactionController::class, 'syncPayment'])->name('sync-payment')->middleware('checkAccess:transactions,edit');

            // Pencatatan refund manual oleh admin (audit trail penuh, tanpa memanggil API payout eksternal).
            Route::post('/{vipTransaction}/refund', [VipTransactionController::class, 'recordManualRefund'])->name('refund')->middleware('checkAccess:transactions,edit');

            // Keputusan admin atas kenaikan harga modal seller (< Rp50 net profit): LANJUTKAN / JANGAN LANJUTKAN.
            Route::post('/{vipTransaction}/price-decision', [VipTransactionController::class, 'decidePrice'])->name('price-decision')->middleware('checkAccess:transactions,edit');
        });

        // --- MODUL TRANSFER MANUAL (rekening tujuan) ---
        Route::prefix('manual-transfer')->name('manual-transfer.')->whereNumber('manualTransferAccount')->group(function () {
            Route::get('/', [ManualTransferAccountController::class, 'index'])->name('index')->middleware('checkAccess:manual-transfer,view');
            Route::put('/qris-manual', [PaymentSettingController::class, 'updateQrisManual'])->name('qris.update')->middleware('checkAccess:manual-transfer,edit');
            Route::post('/', [ManualTransferAccountController::class, 'store'])->name('store')->middleware('checkAccess:manual-transfer,create');
            Route::get('/{manualTransferAccount}', [ManualTransferAccountController::class, 'show'])->name('show')->middleware('checkAccess:manual-transfer,view');
            Route::put('/{manualTransferAccount}', [ManualTransferAccountController::class, 'update'])->name('update')->middleware('checkAccess:manual-transfer,edit');
            Route::patch('/{manualTransferAccount}/toggle', [ManualTransferAccountController::class, 'toggle'])->name('toggle')->middleware('checkAccess:manual-transfer,edit');
            Route::patch('/{manualTransferAccount}/move', [ManualTransferAccountController::class, 'move'])->name('move')->middleware('checkAccess:manual-transfer,edit');
            Route::delete('/{manualTransferAccount}', [ManualTransferAccountController::class, 'destroy'])->name('destroy')->middleware('checkAccess:manual-transfer,delete');
        });

        // --- MODUL AFFILIATE / REFERRAL ---
        Route::prefix('affiliates')->name('affiliates.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\AffiliateController::class, 'index'])
                ->name('index')->middleware('checkAccess:affiliates,view');
            Route::put('/settings', [\App\Http\Controllers\Admin\AffiliateController::class, 'updateSettings'])
                ->name('settings.update')->middleware('checkAccess:affiliates,edit');
            Route::patch('/{affiliate}/status', [\App\Http\Controllers\Admin\AffiliateController::class, 'updateStatus'])
                ->whereNumber('affiliate')->name('status')->middleware('checkAccess:affiliates,edit');
            Route::post('/{affiliate}/resolve-hold', [\App\Http\Controllers\Admin\AffiliateController::class, 'resolveHold'])
                ->whereNumber('affiliate')->name('resolve-hold')->middleware('checkAccess:affiliates,edit');
            Route::post('/payouts/{payout}/approve', [\App\Http\Controllers\Admin\AffiliateController::class, 'approvePayout'])
                ->whereNumber('payout')->name('payouts.approve')->middleware('checkAccess:affiliates,edit');
            Route::post('/payouts/{payout}/reject', [\App\Http\Controllers\Admin\AffiliateController::class, 'rejectPayout'])
                ->whereNumber('payout')->name('payouts.reject')->middleware('checkAccess:affiliates,edit');
        });

        // --- MODUL VOUCHER ---
        Route::prefix('vouchers')->name('vouchers.')->whereNumber('voucher')->group(function () {
            Route::get('/', [VoucherController::class, 'index'])->name('index')->middleware('checkAccess:vouchers,view');
            Route::get('/create', [VoucherController::class, 'create'])->name('create')->middleware('checkAccess:vouchers,create');
            Route::post('/', [VoucherController::class, 'store'])->name('store')->middleware('checkAccess:vouchers,create');
            Route::get('/{voucher}', [VoucherController::class, 'show'])->name('show')->middleware('checkAccess:vouchers,view');
            Route::get('/{voucher}/edit', [VoucherController::class, 'edit'])->name('edit')->middleware('checkAccess:vouchers,edit');
            Route::put('/{voucher}', [VoucherController::class, 'update'])->name('update')->middleware('checkAccess:vouchers,edit');
            Route::patch('/{voucher}/toggle', [VoucherController::class, 'toggle'])->name('toggle')->middleware('checkAccess:vouchers,edit');
            Route::delete('/{voucher}', [VoucherController::class, 'destroy'])->name('destroy')->middleware('checkAccess:vouchers,delete');
        });

        // --- MODUL FILTER KATALOG (tab beranda storefront) ---
        Route::prefix('catalog-filters')->name('catalog-filters.')->whereNumber('catalogFilter')->group(function () {
            Route::get('/', [CatalogFilterController::class, 'index'])->name('index')->middleware('checkAccess:catalog-filters,view');
            Route::post('/', [CatalogFilterController::class, 'store'])->name('store')->middleware('checkAccess:catalog-filters,create');
            Route::get('/{catalogFilter}', [CatalogFilterController::class, 'show'])->name('show')->middleware('checkAccess:catalog-filters,view');
            Route::put('/{catalogFilter}', [CatalogFilterController::class, 'update'])->name('update')->middleware('checkAccess:catalog-filters,edit');
            Route::patch('/{catalogFilter}/toggle', [CatalogFilterController::class, 'toggle'])->name('toggle')->middleware('checkAccess:catalog-filters,edit');
            Route::patch('/{catalogFilter}/move', [CatalogFilterController::class, 'move'])->name('move')->middleware('checkAccess:catalog-filters,edit');
            Route::delete('/{catalogFilter}', [CatalogFilterController::class, 'destroy'])->name('destroy')->middleware('checkAccess:catalog-filters,delete');
        });

        // --- MODUL PENGATURAN PEMBAYARAN (biaya layanan per grup kanal) ---
        Route::prefix('pengaturan-pembayaran')->name('payment-settings.')->group(function () {
            Route::get('/', [PaymentSettingController::class, 'edit'])->name('edit')->middleware('checkAccess:payment-settings,view');
            Route::put('/', [PaymentSettingController::class, 'update'])->name('update')->middleware('checkAccess:payment-settings,edit');
        });

        // --- MODUL SEO (download sitemap.xml & robots.txt) ---
        Route::prefix('seo')->name('seo.')->middleware('checkAccess:seo,view')->group(function () {
            Route::get('/', [SeoSettingController::class, 'index'])->name('index');
            Route::get('/sitemap.xml', [SeoSettingController::class, 'sitemap'])->name('sitemap');
            Route::get('/robots.txt', [SeoSettingController::class, 'robots'])->name('robots');
        });

        // --- MODUL WEBSITE & MAINTENANCE SETTINGS ---
        Route::prefix('maintenance')->name('maintenance-settings.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\MaintenanceSettingController::class, 'edit'])->name('edit')->middleware('checkAccess:maintenance,view');
            Route::put('/', [\App\Http\Controllers\Admin\MaintenanceSettingController::class, 'update'])->name('update')->middleware('checkAccess:maintenance,edit');
        });

        // --- MODUL DEKORASI WEBSITE (SEASONAL THEME MANAGER) ---
        Route::prefix('dekorasi-website')->name('seasonal-themes.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\SeasonalThemeController::class, 'edit'])->name('edit')->middleware('checkAccess:seo,view');
            Route::put('/', [\App\Http\Controllers\Admin\SeasonalThemeController::class, 'update'])->name('update')->middleware('checkAccess:seo,edit');
        });

        // --- MODUL KEAMANAN: CHECKOUT VELOCITY GUARD MONITORING (READ-ONLY REDIS + HISTORI DB) ---
        Route::prefix('security/checkout-guard')->name('security.checkout-guard.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\CheckoutGuardController::class, 'index'])
                ->name('index')->middleware('checkAccess:roles,view');
            Route::post('/{event}/review', [\App\Http\Controllers\Admin\CheckoutGuardController::class, 'review'])
                ->whereNumber('event')->name('review')->middleware('checkAccess:roles,edit');
        });
    });

    // routes/auth.php (Breeze/Fortify bawaan): login, register, forgot-password,
    // dst untuk USER PANEL ADMIN. Nama route tidak berubah (login, register, ...)
    // — hanya fisiknya sekarang di bawah /admin. Middleware 'guest'/'auth' di
    // dalam auth.php tetap berlaku apa adanya.
    require __DIR__ . '/auth.php';
});

// ============================================================
// WEBHOOK — di luar /admin dan tanpa auth, diverifikasi via signature
// ============================================================

// Callback VIP Reseller: diverifikasi lewat X-Client-Signature.
// Wajib dikecualikan dari CSRF di bootstrap/app.php.
Route::post('/webhooks/vipayment', VipaymentWebhookController::class)
    ->middleware('throttle:300,1,webhook-vipayment:')
    ->name('webhooks.vipayment');

// Callback Digiflazz: diverifikasi lewat X-Hub-Signature (HMAC-SHA1 body mentah).
// Fail closed bila DIGIFLAZZ_WEBHOOK_SECRET kosong. Wajib dikecualikan dari CSRF.
Route::post('/webhooks/digiflazz', \App\Http\Controllers\Webhooks\DigiflazzWebhookController::class)
    ->middleware('throttle:300,1,webhook-digiflazz:')
    ->name('webhooks.digiflazz');

// Callback Duitku: diverifikasi lewat MD5(merchantCode + amount + merchantOrderId + apiKey).
// Wajib dikecualikan dari CSRF di bootstrap/app.php.
Route::post('/webhooks/duitku', \App\Http\Controllers\Webhooks\DuitkuWebhookController::class)
    ->middleware('throttle:300,1,webhook-duitku:')
    ->name('webhooks.duitku');
