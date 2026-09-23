<?php

namespace Tests\Unit;

use App\Services\Vipayment\VipaymentClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regresi untuk perbaikan keamanan: profile()/gameServices()/prepaidServices()
 * dulu lewat SDK vipayment/vipayment-php yang mematikan verifikasi TLS
 * (CURLOPT_SSL_VERIFYPEER/VERIFYHOST = false). Sekarang ketiganya WAJIB lewat
 * Illuminate\Support\Facades\Http (verifikasi TLS default aktif), sama seperti
 * jalur order/status. Http::fake() di sini hanya bisa mencegat panggilan yang
 * benar-benar lewat facade Http — kalau salah satu method ini diam-diam
 * dikembalikan ke SDK/cURL langsung, test ini akan gagal karena tidak ada
 * request yang tercatat oleh Http::fake().
 */
class VipaymentClientCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'vipayment.api_id'   => 'ID123',
            'vipayment.api_key'  => 'KEY456',
            'vipayment.base_url' => 'https://vip-reseller.test/api',
        ]);
    }

    public function test_profile_uses_http_client_and_correct_endpoint(): void
    {
        Http::fake([
            'vip-reseller.test/api/profile' => Http::response([
                'result' => true,
                'data'   => ['username' => 'demo', 'balance' => 100000, 'level' => 'Silver'],
            ]),
        ]);

        $profile = app(VipaymentClient::class)->profile();

        $this->assertSame('demo', $profile['username']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://vip-reseller.test/api/profile'
                && $request['key'] === 'KEY456'
                && $request['sign'] === md5('ID123KEY456');
        });
    }

    public function test_game_services_posts_expected_filters_to_game_feature_endpoint(): void
    {
        Http::fake([
            'vip-reseller.test/api/game-feature' => Http::response([
                'result' => true,
                'data'   => [['code' => 'ML1', 'name' => 'Mobile Legends 10 Diamond']],
            ]),
        ]);

        $rows = app(VipaymentClient::class)->gameServices('Mobile Legends', 'available');

        $this->assertCount(1, $rows);
        $this->assertSame('ML1', $rows[0]['code']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://vip-reseller.test/api/game-feature'
                && $request['type'] === 'services'
                && $request['filter_game'] === 'Mobile Legends'
                && $request['filter_status'] === 'available';
        });
    }

    public function test_prepaid_services_posts_expected_filters_to_prepaid_endpoint(): void
    {
        Http::fake([
            'vip-reseller.test/api/prepaid' => Http::response([
                'result' => true,
                'data'   => [['code' => 'PLN5', 'name' => 'Token PLN 5000']],
            ]),
        ]);

        $rows = app(VipaymentClient::class)->prepaidServices('type', 'token-pln');

        $this->assertCount(1, $rows);
        $this->assertSame('PLN5', $rows[0]['code']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://vip-reseller.test/api/prepaid'
                && $request['type'] === 'services'
                && $request['filter_type'] === 'type'
                && $request['filter_value'] === 'token-pln';
        });
    }

    public function test_vipayment_sdk_dependency_is_no_longer_installed(): void
    {
        $this->assertFalse(
            class_exists(\Vipayment\Vipayment::class),
            'vipayment/vipayment-php mematikan verifikasi TLS di connect() — dependency ini harus tetap dihapus.'
        );
    }
}
