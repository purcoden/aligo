<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

/*
| API storefront (aligo-static).
|
| Autentikasi memakai Sanctum personal access token, bukan session: storefront
| adalah situs statis di origin berbeda, jadi cookie session tidak relevan.
| Token dikirim sebagai header Authorization: Bearer <token>.
|
| Jalankan `php artisan install:api` bila routes/api.php belum terdaftar.
*/

Route::prefix('v1')->name('api.')->group(function () {

    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->name('register')->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->name('login')->middleware('throttle:10,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me'])->name('me');
            Route::put('/me', [AuthController::class, 'update'])->name('update');
            Route::put('/password', [AuthController::class, 'changePassword'])->name('password');
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        });
    });

    // Checkout dan pelacakan sengaja tanpa middleware auth: tamu harus bisa
    // memakainya. Bila Bearer token dikirim, controller membacanya lewat
    // guard sanctum sehingga pesanan tetap tertaut ke akun pelanggan.
    Route::post('/checkout', [CheckoutController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('checkout');

    Route::get('/transactions/{reference}', [TransactionController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('transactions.show');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    });

});
