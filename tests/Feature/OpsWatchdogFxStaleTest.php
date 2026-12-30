<?php

namespace Tests\Feature;

use App\Support\InternationalCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OpsWatchdogFxStaleTest extends TestCase
{
    use RefreshDatabase;

    private string $tempFxFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->tempFxFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aligo_watchdog_fx_' . uniqid('', true) . '.json';
        config([
            'international_payment.fx_refresh.storage_path' => $this->tempFxFile,
            'international_payment.rate_ttl_hours'          => 24,
            'ops.stale_after_minutes'                       => [],
        ]);
        InternationalCurrency::forgetLiveRatesCache();
    }

    protected function tearDown(): void
    {
        @unlink($this->tempFxFile);
        InternationalCurrency::forgetLiveRatesCache();
        parent::tearDown();
    }

    public function test_watchdog_reports_no_fx_stale_when_rates_are_fresh(): void
    {
        file_put_contents($this->tempFxFile, json_encode([
            'rate_source'       => 'Frankfurter (ECB Reference Rates)',
            'rate_effective_at' => Carbon::now('Asia/Jakarta')->subHours(2)->toIso8601String(),
            'rates'             => ['MY' => 4440.0, 'TH' => 544.0, 'SG' => 14200.0, 'JP' => 114.0, 'KR' => 13.9],
        ]));
        InternationalCurrency::forgetLiveRatesCache();

        $this->artisan('ops:watchdog --dry-run')
            ->expectsOutput('Semua normal.')
            ->assertExitCode(0);
    }

    public function test_watchdog_detects_and_logs_stale_fx_rates_without_mutating_file(): void
    {
        $staleAt = Carbon::now('Asia/Jakarta')->subHours(30)->toIso8601String();
        $originalJson = json_encode([
            'rate_source'       => 'Frankfurter (ECB Reference Rates)',
            'rate_effective_at' => $staleAt,
            'rates'             => ['MY' => 4440.0, 'TH' => 544.0, 'SG' => 14200.0, 'JP' => 114.0, 'KR' => 13.9],
        ]);
        file_put_contents($this->tempFxFile, $originalJson);
        InternationalCurrency::forgetLiveRatesCache();

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) => $msg === 'ops.watchdog.fx_stale' && $ctx['rate_effective_at'] === $staleAt);

        $this->artisan('ops:watchdog --dry-run')
            ->expectsOutputToContain('Kurs mata uang internasional melewati TTL 24 jam')
            ->assertExitCode(0);

        $this->assertSame($originalJson, file_get_contents($this->tempFxFile));
    }
}
