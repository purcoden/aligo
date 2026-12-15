<?php

namespace Tests\Feature;

use App\Services\Tripay\TripayClient;
use App\Services\Vipayment\VipaymentClient;
use App\Support\DevSimulator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DevSimulatorAndFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_simulator_is_disabled_by_default(): void
    {
        config()->set('dev_simulator.enabled', false);

        $this->assertFalse(DevSimulator::isActive('vipayment'));
        $this->assertFalse(DevSimulator::isActive('tripay'));
        $this->assertFalse(DevSimulator::isActive('storage'));
    }

    public function test_dev_simulator_vipayment_works_without_external_http(): void
    {
        Http::fake();

        config()->set('dev_simulator.enabled', true);
        config()->set('dev_simulator.services.vipayment', true);
        config()->set('vipayment.enabled', true);   // adapter legacy hanya diuji saat sengaja dinyalakan
        config()->set('vipayment.api_id', '');
        config()->set('vipayment.api_key', '');

        $client = new VipaymentClient();

        $this->assertTrue($client->isSimulated());

        $nick = $client->gameNickname('mobile-legends', '12345678', '1234');
        $this->assertSame('DevPlayer_12345678', $nick['nickname']);
        $this->assertSame('Indonesia', $nick['country']);

        $order = $client->orderGame('ML86', '12345678', '1234');
        $this->assertSame('success', $order['status']);
        $this->assertStringStartsWith('DEV-VIP-G-', $order['trxid']);

        $status = $client->status('game', $order['trxid']);
        $this->assertSame('success', $status['status']);

        Http::assertNothingSent();
    }

    public function test_dev_simulator_tripay_works_without_external_http(): void
    {
        Http::fake();

        config()->set('dev_simulator.enabled', true);
        config()->set('dev_simulator.services.tripay', true);
        config()->set('tripay.api_key', '');
        config()->set('tripay.private_key', '');
        config()->set('tripay.merchant_code', '');

        $client = new TripayClient();

        $this->assertTrue($client->isSimulated());

        $channels = $client->paymentChannels();
        $this->assertIsArray($channels);
        $this->assertNotEmpty($channels);

        $tx = $client->createTransaction([
            'merchant_ref' => 'FAV-DEV-001',
            'method'       => 'BRIVA',
            'amount'       => 25000,
        ]);

        $this->assertSame('FAV-DEV-001', $tx['merchant_ref']);
        $this->assertSame('UNPAID', $tx['status']);
        $this->assertNotEmpty($tx['pay_code']);

        Http::assertNothingSent();
    }

    public function test_real_credentials_always_override_dev_simulator(): void
    {
        config()->set('dev_simulator.enabled', true);
        config()->set('dev_simulator.services.vipayment', true);
        config()->set('vipayment.api_id', 'real-id');
        config()->set('vipayment.api_key', 'real-key');

        $client = new VipaymentClient();
        $this->assertTrue($client->isConfigured());
        $this->assertFalse($client->isSimulated());
    }

    public function test_global_catalog_search_api_returns_json(): void
    {
        $this->getJson('/katalog/cari')
            ->assertStatus(200)
            ->assertJsonIsArray();
    }
}
