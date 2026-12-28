<?php

namespace Tests\Feature;

use App\Models\PaymentSetting;
use App\Services\Duitku\DuitkuClient;
use App\Support\PaymentChannelCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuitkuChannelSyncTest extends TestCase
{
    use RefreshDatabase;

    private const ACTIVE_DUITKU_D25083_CODES = [
        // Virtual Account (12)
        'I1', 'BR', 'M2', 'BT', 'B1', 'BV', 'DM', 'VA', 'AG', 'S1', 'NC', 'A1',
        // E-Wallet (4)
        'DA', 'OV', 'SA', 'LA',
        // Retail (1)
        'FT',
        // QRIS (1)
        'SP',
    ];

    public function test_all_18_active_duitku_channels_are_mapped_with_existing_local_logos(): void
    {
        $mappedCodes = [];
        foreach (config('payment_channels.groups') as $group) {
            foreach ($group['methods'] as $method) {
                $duitku = $method['duitku'] ?? null;
                if ($duitku === null) {
                    continue;
                }
                foreach ((array) $duitku as $code) {
                    $mappedCodes[] = strtoupper((string) $code);
                }
                $logoPath = public_path('assets/images/payment/' . $method['logo']);
                $this->assertFileExists($logoPath, "Logo missing for {$method['label']}: {$method['logo']}");
            }
        }

        foreach (self::ACTIVE_DUITKU_D25083_CODES as $activeCode) {
            $this->assertContains($activeCode, $mappedCodes, "Active Duitku code {$activeCode} is not mapped.");
        }
    }

    public function test_storefront_catalog_exposes_all_18_active_duitku_channels_and_hides_inactive_ones(): void
    {
        $mock = $this->mock(DuitkuClient::class);
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('activeChannelCodes')->andReturn(self::ACTIVE_DUITKU_D25083_CODES);

        $groups = PaymentChannelCatalog::forStorefront();

        $vaCodes = collect($groups['virtual_account']['methods'] ?? [])->pluck('code')->all();
        $ewalletCodes = collect($groups['ewallet']['methods'] ?? [])->pluck('code')->all();
        $cstoreCodes = collect($groups['cstore']['methods'] ?? [])->pluck('code')->all();
        $qrisCodes = collect($groups['qris']['methods'] ?? [])->pluck('code')->all();

        // 12 active VA channels
        $this->assertEqualsCanonicalizing(
            ['bni', 'bri', 'mandiri', 'permata', 'cimb', 'maybank', 'bsi', 'danamon', 'artha_graha', 'sampoerna', 'bnc', 'atm_bersama'],
            $vaCodes
        );

        // Inactive / non-Duitku VA channels must be excluded
        $this->assertNotContains('bca', $vaCodes);
        $this->assertNotContains('muamalat', $vaCodes);
        $this->assertNotContains('ocbc', $vaCodes);
        $this->assertNotContains('sinarmas', $vaCodes);
        $this->assertNotContains('otherbank', $vaCodes);

        // 4 active E-Wallet channels
        $this->assertEqualsCanonicalizing(['ovo', 'dana', 'shopeepay', 'linkaja'], $ewalletCodes);

        // 1 active Retail channel (Alfamart / FT), Indomaret excluded
        $this->assertSame(['alfamart'], $cstoreCodes);

        // 1 active QRIS channel (SP)
        $this->assertSame(['qris'], $qrisCodes);
    }

    public function test_new_duitku_channel_fees_match_d25083_tariffs_without_deficit(): void
    {
        $setting = PaymentSetting::current();

        // Flat VA channels
        foreach ([10000, 50000, 100000, 250000] as $amount) {
            $this->assertSame(1500, $setting->feeFor('va_cstore', $amount, 'artha_graha'));
            $this->assertSame(1500, $setting->feeFor('va_cstore', $amount, 'sampoerna'));
            $this->assertSame(3000, $setting->feeFor('va_cstore', $amount, 'bnc'));
            $this->assertSame(3000, $setting->feeFor('va_cstore', $amount, 'atm_bersama'));
            $this->assertSame(3000, $setting->feeFor('va_cstore', $amount, 'maybank'));

            // LinkAja: Rp 1 + 1.67% gross-up
            $fee = $setting->feeFor('ewallet', $amount, 'linkaja');
            $gross = $amount + $fee;
            $duitkuCut = 1 + ($gross * 0.0167);
            $netReceived = $gross - $duitkuCut;

            $this->assertGreaterThanOrEqual($amount, $netReceived, "LinkAja net deficit for amount {$amount}");
            $this->assertLessThanOrEqual($amount + 2, $netReceived, "LinkAja overcharged for amount {$amount}");
        }
    }

    public function test_inactive_or_disabled_channels_are_rejected_at_backend(): void
    {
        $mock = $this->mock(DuitkuClient::class);
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('activeChannelCodes')->andReturn(self::ACTIVE_DUITKU_D25083_CODES);

        // Inactive in Duitku D25083
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'bca'));
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'muamalat'));
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('cstore', 'indomaret'));

        // Active in Duitku, allowed by default
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'artha_graha'));
        $this->assertTrue(PaymentChannelCatalog::isMethodAvailable('ewallet', 'linkaja'));

        // Manually toggled OFF by admin -> rejected even if active in Duitku
        $setting = PaymentSetting::current();
        $setting->artha_graha_enabled = false;
        $setting->linkaja_enabled = false;
        $setting->save();

        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('virtual_account', 'artha_graha'));
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('ewallet', 'linkaja'));
    }

    public function test_duitku_ft_retail_channel_exposes_alfamart_pegadaian_pos_indonesia_label_and_fee(): void
    {
        $mock = $this->mock(DuitkuClient::class);
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('activeChannelCodes')->andReturn(self::ACTIVE_DUITKU_D25083_CODES);

        $setting = PaymentSetting::current();
        $setting->alfamart_fee = 2500;
        $setting->save();

        $groups = PaymentChannelCatalog::forStorefront();
        $retailMethods = $groups['cstore']['methods'] ?? [];

        $this->assertCount(1, $retailMethods);
        $this->assertSame('alfamart', $retailMethods[0]['code']);
        $this->assertSame('Alfamart / Pegadaian / Pos Indonesia', $retailMethods[0]['label']);
        $this->assertStringEndsWith('assets/images/payment/retail-ft.webp', $retailMethods[0]['logo']);
        $this->assertFileExists(public_path('assets/images/payment/retail-ft.webp'));
        $this->assertSame(2500, $setting->feeFor('va_cstore', 50000, 'alfamart'));
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('cstore', 'indomaret'));
        $this->assertFalse(PaymentChannelCatalog::isMethodAvailable('cstore', 'alfamidi'));
    }

    public function test_for_storefront_calls_active_channel_codes_at_most_once_per_request(): void
    {
        $mock = $this->mock(DuitkuClient::class);
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('activeChannelCodes')->once()->andReturn(self::ACTIVE_DUITKU_D25083_CODES);

        $groups = PaymentChannelCatalog::forStorefront();

        $this->assertArrayHasKey('qris', $groups);
        $this->assertArrayHasKey('virtual_account', $groups);
    }

    public function test_duitku_failure_uses_negative_cache_and_keeps_static_fallback_without_amplification(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        config([
            'duitku.merchant_code' => 'D25083',
            'duitku.api_key' => 'test-secret-key-000',
            'duitku.is_production' => false,
            'duitku.base_url' => 'https://sandbox.duitku.com/webapi/api/merchant',
            'duitku.channel_negative_cache_seconds' => 90,
            'duitku.channel_timeout' => 3,
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'sandbox.duitku.com/*' => \Illuminate\Support\Facades\Http::response(['Message' => 'Upstream timeout'], 504),
        ]);

        // Request 1: gagal -> fallback ke katalog statis, hanya 1 panggilan HTTP (bukan 21x)
        $groupsFirst = PaymentChannelCatalog::forStorefront();
        $this->assertArrayHasKey('qris', $groupsFirst);
        $this->assertArrayHasKey('virtual_account', $groupsFirst);
        \Illuminate\Support\Facades\Http::assertSentCount(1);

        // Request 2 (instance baru): tertahan negative cache -> 0 panggilan HTTP tambahan
        $freshClient = new DuitkuClient();
        $this->app->instance(DuitkuClient::class, $freshClient);
        $groupsSecond = PaymentChannelCatalog::forStorefront();
        $this->assertArrayHasKey('qris', $groupsSecond);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
    }
}
