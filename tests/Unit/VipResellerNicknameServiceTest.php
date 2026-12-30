<?php

namespace Tests\Unit;

use App\Services\Vipayment\VipaymentRejectedException;
use App\Services\VipReseller\VipResellerNicknameService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class VipResellerNicknameServiceTest extends TestCase
{
    private const FAKE_ID  = 'test_api_id_123';
    private const FAKE_KEY = 'super_secret_key_xyz';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'vip_reseller.enabled'  => true,
            'vip_reseller.base_url' => 'https://vip-reseller.co.id/api',
            'vip_reseller.api_id'   => self::FAKE_ID,
            'vip_reseller.api_key'  => self::FAKE_KEY,
            'vip_reseller.timeout'  => 5,
        ]);
    }

    public function test_lookup_sends_valid_signature_and_returns_nickname(): void
    {
        Http::fake([
            'https://vip-reseller.co.id/api/game-feature' => Http::response([
                'result'  => true,
                'data'    => 'AligoPlayer99',
                'country' => ['name' => 'Indonesia'],
            ], 200),
        ]);

        $res = (new VipResellerNicknameService())->lookup('mobile-legends', '12345678', '1234');

        $this->assertSame('AligoPlayer99', $res['nickname']);
        $this->assertSame('Indonesia', $res['country']);

        Http::assertSent(function (Request $req): bool {
            $data = $req->data();

            return $req->url() === 'https://vip-reseller.co.id/api/game-feature'
                && ($data['key'] ?? null) === self::FAKE_KEY
                && ($data['sign'] ?? null) === md5(self::FAKE_ID . self::FAKE_KEY)
                && ($data['type'] ?? null) === 'get-nickname'
                && ($data['code'] ?? null) === 'mobile-legends'
                && ($data['target'] ?? null) === '12345678'
                && ($data['additional_target'] ?? null) === '1234';
        });
    }

    public function test_lookup_rejects_invalid_inputs(): void
    {
        Http::fake();
        $svc = new VipResellerNicknameService();

        $this->expectException(InvalidArgumentException::class);
        $svc->lookup('bad code!', '12345');
    }

    public function test_lookup_throws_rejected_exception_and_redacts_credentials(): void
    {
        Http::fake([
            'https://vip-reseller.co.id/api/game-feature' => Http::response([
                'result'  => false,
                'message' => 'ID tidak ditemukan untuk key ' . self::FAKE_KEY,
            ], 200),
        ]);

        try {
            (new VipResellerNicknameService())->lookup('free-fire', '999999999');
            $this->fail('Expected VipaymentRejectedException');
        } catch (VipaymentRejectedException $e) {
            $this->assertStringNotContainsString(self::FAKE_KEY, $e->getMessage());
            $this->assertStringNotContainsString(self::FAKE_ID, $e->getMessage());
        }
    }

    public function test_lookup_handles_timeout_gracefully(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $this->expectException(RuntimeException::class);
        (new VipResellerNicknameService())->lookup('valorant', 'Player#ID1');
    }

    public function test_lookup_blocks_when_service_disabled(): void
    {
        config(['vip_reseller.enabled' => false]);
        Http::fake();

        $this->assertFalse(VipResellerNicknameService::isEnabled());
        $this->expectException(RuntimeException::class);
        (new VipResellerNicknameService())->lookup('mobile-legends', '12345678', '1234');
    }

    public function test_verification_binding_blocks_tampering_and_expiry(): void
    {
        config(['vip_reseller.active_games' => ['mobile-legends'], 'vip_reseller.verify_ttl' => 300]);
        $svc = new VipResellerNicknameService();

        $this->assertTrue(VipResellerNicknameService::isGameActive('mobile-legends'));
        $this->assertFalse(VipResellerNicknameService::isGameActive('free-fire'));

        $svc->rememberVerified('s:abc', 'mobile-legends', '12345678', '1234', 'AligoPlayer99');

        $this->assertTrue($svc->hasValidVerification('s:abc', 'mobile-legends', '12345678', '1234'));
        // Manipulasi target, zone, game, atau sesi lain wajib ditolak
        $this->assertFalse($svc->hasValidVerification('s:abc', 'mobile-legends', '99999999', '1234'));
        $this->assertFalse($svc->hasValidVerification('s:abc', 'mobile-legends', '12345678', '9999'));
        $this->assertFalse($svc->hasValidVerification('s:abc', 'free-fire', '12345678', '1234'));
        $this->assertFalse($svc->hasValidVerification('s:other', 'mobile-legends', '12345678', '1234'));

        // Kedaluwarsa > 5 menit
        $this->travel(6)->minutes();
        $this->assertFalse($svc->hasValidVerification('s:abc', 'mobile-legends', '12345678', '1234'));
    }

    public function test_nickname_region_resolver_validates_known_regions_and_never_falls_back_to_indonesia(): void
    {
        $this->assertSame(['code' => 'ID', 'name' => 'Indonesia'], \App\Support\NicknameRegionResolver::resolve('Indonesia'));
        $this->assertSame(['code' => 'MY', 'name' => 'Malaysia'], \App\Support\NicknameRegionResolver::resolve(['name' => 'Malaysia']));
        $this->assertSame(['code' => 'SG', 'name' => 'Singapore'], \App\Support\NicknameRegionResolver::resolve('Singapura'));
        $this->assertSame(['code' => 'TH', 'name' => 'Thailand'], \App\Support\NicknameRegionResolver::resolve('th'));
        $this->assertSame(['code' => 'JP', 'name' => 'Japan'], \App\Support\NicknameRegionResolver::resolve(['code' => 'jp', 'name' => 'Jepang']));
        $this->assertSame(['code' => 'KR', 'name' => 'South Korea'], \App\Support\NicknameRegionResolver::resolve('Korea Selatan'));
        $this->assertSame(['code' => 'BR', 'name' => 'Brazil'], \App\Support\NicknameRegionResolver::resolve('Brasil'));

        // Nilai kosong, tidak valid, atau tidak dikenal wajib null (tidak pernah default ID)
        foreach ([null, '', '   ', 'XX', 'Global', 'Unknown', '-', ['name' => 'Atlantis'], 123] as $invalid) {
            $this->assertNull(\App\Support\NicknameRegionResolver::resolve($invalid));
        }
    }

    public function test_lookup_returns_validated_region_only_when_provider_supplies_valid_region(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        Http::fake([
            'https://vip-reseller.co.id/api/game-feature' => Http::sequence()
                ->push(['result' => true, 'data' => 'PlayerMY', 'country' => ['name' => 'Malaysia']], 200)
                ->push(['result' => true, 'data' => 'PlayerNoRegion'], 200)
                ->push(['result' => true, 'data' => 'PlayerInvalidRegion', 'country' => ['name' => 'UnknownRegion']], 200),
        ]);

        $svc = new VipResellerNicknameService();

        $withRegion = $svc->lookup('free-fire', '100001');
        $this->assertSame('PlayerMY', $withRegion['nickname']);
        $this->assertSame(['code' => 'MY', 'name' => 'Malaysia'], $withRegion['region']);

        $withoutRegion = $svc->lookup('free-fire', '100002');
        $this->assertSame('PlayerNoRegion', $withoutRegion['nickname']);
        $this->assertNull($withoutRegion['region']);

        $invalidRegion = $svc->lookup('free-fire', '100003');
        $this->assertSame('PlayerInvalidRegion', $invalidRegion['nickname']);
        $this->assertNull($invalidRegion['region']);
    }
}
