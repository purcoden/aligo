<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductAttributeController;
use App\Http\Controllers\WooSyncController;
use App\Http\Controllers\VipServiceController;
use App\Http\Controllers\VipTransactionController;
use App\Http\Controllers\ServiceCategoryController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\Webhooks\VipaymentWebhookController;
use App\Http\Controllers\Webhooks\MidtransWebhookController;
use App\Http\Controllers\Store\StorefrontController;
use App\Http\Controllers\Store\AuthController as StoreAuthController;
use App\Http\Controllers\Api\CheckoutController;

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

// Binding eksplisit ke kolom slug; binding default {serviceCategory} milik
// panel admin tetap memakai id dan tidak ikut berubah.
Route::get('/produk/{category:slug}', [StorefrontController::class, 'product'])
    ->name('storefront.product');

// Cek ID / nickname ke provider. Dibatasi rate-nya karena setiap panggilan
// diteruskan ke VIP Reseller — tanpa batas, form ini jadi alat orang lain
// untuk memakai kuota API kita.
Route::post('/produk/{category:slug}/cek-id', [StorefrontController::class, 'checkId'])
    ->middleware('throttle:30,1')
    ->name('storefront.check-id');

// Auth session pelanggan — guard 'customer', terpisah dari guard 'web' panel
// admin. 'guest:customer' / 'auth:customer' supaya pelanggan yang sudah
// login tidak bisa membuka /masuk atau /daftar lagi, dan logout hanya bisa
// dipicu oleh pelanggan yang memang sedang login.
Route::middleware('guest:customer')->group(function () {
    Route::get('/masuk', [StoreAuthController::class, 'showLogin'])->name('storefront.login');
    Route::post('/masuk', [StoreAuthController::class, 'login'])->name('storefront.login.submit');
    Route::get('/daftar', [StoreAuthController::class, 'showRegister'])->name('storefront.register');
    Route::post('/daftar', [StoreAuthController::class, 'register'])->name('storefront.register.submit');
});

// Checkout dari halaman produk. Controllernya sama persis dengan
// /api/v1/checkout; yang berbeda hanya grup middleware — di sini sesi aktif,
// sehingga pesanan pelanggan yang sudah login tertaut ke akunnya.
Route::post('/checkout', [CheckoutController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('storefront.checkout');

Route::post('/keluar', [StoreAuthController::class, 'logout'])
    ->middleware('auth:customer')
    ->name('storefront.logout');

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

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('index')->middleware('checkAccess:users,view');
            Route::post('/', [UserController::class, 'store'])->name('store')->middleware('checkAccess:users,create');
            Route::put('/{user}', [UserController::class, 'update'])->name('update')->middleware('checkAccess:users,edit');
            Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy')->middleware('checkAccess:users,delete');
        });

        // --- PROTEKSI MODUL ROLES ---
        Route::prefix('roles')->name('roles.')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index')->middleware('checkAccess:roles,view');
            Route::post('/', [RoleController::class, 'store'])->name('store')->middleware('checkAccess:roles,create');
            Route::get('/{id}/edit_json', [RoleController::class, 'editJson'])->name('edit_json')->middleware('checkAccess:roles,edit');
            Route::put('/{id}', [RoleController::class, 'update'])->name('update')->middleware('checkAccess:roles,edit');
            Route::delete('/bulk-delete', [RoleController::class, 'bulkDestroy'])->name('bulk_destroy')->middleware('checkAccess:roles,delete');
            Route::delete('/{id}', [RoleController::class, 'destroy'])->name('destroy')->middleware('checkAccess:roles,delete');
        });

        // --- MODUL SERVICES (VIP RESELLER) ---
        // Tiga katalog (game, prepaid, social) berbagi satu controller & satu slug modul.
        // Rute statis dan /item/* harus di atas /{kind} supaya tidak tertelan wildcard.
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

            Route::post('/{kind}/sync', [VipServiceController::class, 'sync'])->name('sync')->middleware('checkAccess:services,create');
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

        // --- MODUL CUSTOMER ---
        Route::prefix('customers')->name('customers.')->whereNumber('customer')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])->name('index')->middleware('checkAccess:customers,view');
            Route::get('/search', [CustomerController::class, 'search'])->name('search')->middleware('checkAccess:transactions,create');
            Route::post('/', [CustomerController::class, 'store'])->name('store')->middleware('checkAccess:customers,create');
            Route::get('/{customer}', [CustomerController::class, 'show'])->name('show')->middleware('checkAccess:customers,view');
            Route::put('/{customer}', [CustomerController::class, 'update'])->name('update')->middleware('checkAccess:customers,edit');
            Route::patch('/{customer}/toggle', [CustomerController::class, 'toggle'])->name('toggle')->middleware('checkAccess:customers,edit');
            Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy')->middleware('checkAccess:customers,delete');
        });

        // --- MODUL TRANSAKSI ---
        Route::prefix('transactions')->name('transactions.')->group(function () {
            Route::get('/', [VipTransactionController::class, 'index'])->name('index')->middleware('checkAccess:transactions,view');
            Route::post('/', [VipTransactionController::class, 'store'])->name('store')->middleware('checkAccess:transactions,create');
            Route::get('/{vipTransaction}', [VipTransactionController::class, 'show'])->name('show')->middleware('checkAccess:transactions,view');
            Route::post('/{vipTransaction}/refresh', [VipTransactionController::class, 'refresh'])->name('refresh')->middleware('checkAccess:transactions,edit');
            Route::post('/{vipTransaction}/retry', [VipTransactionController::class, 'retry'])->name('retry')->middleware('checkAccess:transactions,edit');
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
Route::post('/webhooks/vipayment', VipaymentWebhookController::class)->name('webhooks.vipayment');

// Callback Midtrans: diverifikasi lewat signature_key SHA512.
// Wajib dikecualikan dari CSRF di bootstrap/app.php dan didaftarkan sebagai
// Payment Notification URL di dashboard Midtrans.
Route::post('/webhooks/midtrans', MidtransWebhookController::class)->name('webhooks.midtrans');
