<?php

namespace Tests;

use App\Support\InternationalCurrency;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes TIDAK boleh menghubungi provider nyata (Tripay, VIP Reseller, dst.):
        // permintaan HTTP tanpa Http::fake() di tes langsung gagal alih-alih keluar
        // ke jaringan, walaupun .env lokal berisi kunci sungguhan.
        Http::preventStrayRequests();

        // Pastikan tes FX / Cross-Border berjalan mandiri tanpa bergantung pada
        // file storage/app/fx_rates_live.json Production atau tanggal statis config.
        config([
            'international_payment.rate_effective_at' => now()->toIso8601String(),
            'international_payment.fx_refresh.storage_path' => storage_path('framework/testing/fx_rates_test.json'),
        ]);
        @unlink(storage_path('framework/testing/fx_rates_test.json'));
        InternationalCurrency::forgetLiveRatesCache();
    }
}
