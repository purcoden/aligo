<?php

use App\Http\Controllers\Api\CsGatewayController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ALIGO CS Gateway Routes (Read-Only, Isolated)
|--------------------------------------------------------------------------
|
| Rute khusus layanan AI Customer Service (Hermes / Local LLM).
| Terisolasi penuh dari grup middleware 'web' (tanpa sesi pelanggan/admin
| dan tanpa cookie CSRF). Autentikasi, IP/CIDR allowlist, penolakan proxy
| publik, rate limit pra-auth, dan rate limit global dinamis seluruhnya
| ditegakkan di AuthenticateCsGateway.
|
| DILARANG menambahkan rute mutasi (PUT/PATCH/DELETE atau operasi finansial).
*/

Route::prefix('api/cs-gateway/v1')
    ->name('cs-gateway.')
    ->middleware(['cs.gateway.auth'])
    ->group(function () {
        Route::get('/health', [CsGatewayController::class, 'health'])->name('health');
        Route::get('/catalog', [CsGatewayController::class, 'catalog'])->name('catalog.index');
        Route::get('/catalog/{slug}', [CsGatewayController::class, 'catalogDetail'])->name('catalog.show');
        Route::get('/payment-methods', [CsGatewayController::class, 'paymentMethods'])->name('payment-methods');
        Route::get('/faqs', [CsGatewayController::class, 'faqs'])->name('faqs');
        Route::get('/policies', [CsGatewayController::class, 'policies'])->name('policies');

        // Menggunakan POST agar PII kontak verifikasi kepemilikan tidak pernah
        // masuk URL query string atau Nginx access log. Tetap 100% read-only.
        Route::post('/orders/status', [CsGatewayController::class, 'orderStatus'])->name('orders.status');
        Route::post('/complaints/guidance', [CsGatewayController::class, 'complaintGuidance'])->name('complaints.guidance');
    });
