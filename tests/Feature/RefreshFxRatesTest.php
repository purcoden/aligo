<?php

namespace Tests\Feature;

use App\Support\InternationalCurrency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RefreshFxRatesTest extends TestCase
{
    private string $tempFxFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempFxFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aligo_fx_test_' . uniqid('', true) . '.json';
        config(['international_payment.fx_refresh.storage_path' => $this->tempFxFile]);
        InternationalCurrency::forgetLiveRatesCache();
    }

    protected function tearDown(): void
    {
        @unlink($this->tempFxFile);
        InternationalCurrency::forgetLiveRatesCache();
        parent::tearDown();
    }

    public function test_primary_frankfurter_refresh_persists_rates_and_updates_international_currency(): void
    {
        Http::fake([
            'api.frankfurter.dev/*' => Http::response([
                'amount' => 1.0,
                'base'   => 'IDR',
                'date'   => '2026-12-30',
                'rates'  => [
                    'MYR' => 0.00022526, // ~4439.3146
                    'THB' => 0.0018381,  // ~544.0400
                    'SGD' => 0.00007039, // ~14206.5634
                    'JPY' => 0.008785,   // ~113.8304
                    'KRW' => 0.072073,   // ~13.8748
                ],
            ], 200),
        ]);

        $this->artisan('fx:refresh-rates')
            ->assertExitCode(0);

        $this->assertFileExists($this->tempFxFile);

        $my = InternationalCurrency::forCountry('MY');
        $this->assertNotNull($my);
        $this->assertEqualsWithDelta(4439.3146, $my['rate_idr_per_unit'], 0.01);

        $storefront = InternationalCurrency::forStorefront('MY');
        $this->assertNotNull($storefront);
        $this->assertStringContainsString('Frankfurter', $storefront['rateSource']);
        $this->assertFalse($storefront['rateIsStale']);
    }

    public function test_falls_back_to_secondary_source_when_primary_fails(): void
    {
        Http::fake([
            'api.frankfurter.dev/*' => Http::response(['error' => 'upstream down'], 503),
            'open.er-api.com/*'     => Http::response([
                'result'                => 'success',
                'base_code'             => 'IDR',
                'time_last_update_unix' => Carbon::now('Asia/Jakarta')->timestamp,
                'rates'                 => [
                    'MYR' => 0.000225,
                    'THB' => 0.00184,
                    'SGD' => 0.0000705,
                    'JPY' => 0.0088,
                    'KRW' => 0.072,
                ],
            ], 200),
        ]);

        $this->artisan('fx:refresh-rates')
            ->assertExitCode(0);

        $this->assertFileExists($this->tempFxFile);
        $my = InternationalCurrency::forCountry('MY');
        $this->assertEqualsWithDelta(4444.4444, $my['rate_idr_per_unit'], 0.01);
        $this->assertStringContainsString('ExchangeRate-API', InternationalCurrency::activeRateSource());
    }

    public function test_sanity_bounds_reject_corrupt_rates_and_preserve_previous_valid_file(): void
    {
        $previous = [
            'rate_source'       => 'Previous Valid Feed',
            'rate_effective_at' => Carbon::now('Asia/Jakarta')->toIso8601String(),
            'rates'             => [
                'MY' => 4440.0,
                'TH' => 543.0,
                'SG' => 14170.0,
                'JP' => 114.0,
                'KR' => 13.8,
            ],
        ];
        file_put_contents($this->tempFxFile, json_encode($previous));

        Http::fake([
            'api.frankfurter.dev/*' => Http::response([
                'base'  => 'IDR',
                'date'  => '2026-12-30',
                'rates' => [
                    'MYR' => 0.0000001, // 10,000,000 IDR per MYR -> out of bounds!
                    'THB' => 0.0018381,
                    'SGD' => 0.00007039,
                    'JPY' => 0.008785,
                    'KRW' => 0.072073,
                ],
            ], 200),
            'open.er-api.com/*' => Http::response([], 500),
        ]);

        $this->artisan('fx:refresh-rates')
            ->assertExitCode(1);

        InternationalCurrency::forgetLiveRatesCache();
        $my = InternationalCurrency::forCountry('MY');
        $this->assertEquals(4440.0, $my['rate_idr_per_unit']);
        $this->assertSame('Previous Valid Feed', InternationalCurrency::activeRateSource());
    }

    public function test_stale_rate_detection_and_order_snapshot_immutability(): void
    {
        $snapshotBefore = InternationalCurrency::buildOrderSnapshot('MY', 5030, 35, 5065);
        $this->assertNotNull($snapshotBefore);
        $lockedRate = $snapshotBefore['rate_idr_per_unit'];
        $lockedDisplayTotal = $snapshotBefore['display_total_label'];

        // Simulate FX rate change after order creation
        file_put_contents($this->tempFxFile, json_encode([
            'rate_source'       => 'Updated Feed',
            'rate_effective_at' => Carbon::now('Asia/Jakarta')->subHours(30)->toIso8601String(),
            'rates'             => [
                'MY' => 4800.0,
                'TH' => 560.0,
                'SG' => 14500.0,
                'JP' => 120.0,
                'KR' => 14.5,
            ],
        ]));
        InternationalCurrency::forgetLiveRatesCache();

        $this->assertTrue(InternationalCurrency::isRateStale());
        $this->assertEquals(4800.0, InternationalCurrency::forCountry('MY')['rate_idr_per_unit']);

        // Existing snapshot remains immutable
        $this->assertSame($lockedRate, $snapshotBefore['rate_idr_per_unit']);
        $this->assertSame($lockedDisplayTotal, $snapshotBefore['display_total_label']);
        $this->assertSame(5065, $snapshotBefore['idr_total_amount']);
    }
}
