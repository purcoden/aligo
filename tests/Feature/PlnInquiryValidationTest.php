<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzClient;
use App\Support\PlnInquiryCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlnInquiryValidationTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlnCategoryAndService(): array
    {
        $category = ServiceCategory::create([
            'name' => 'PLN',
            'label' => 'PLN',
            'slug' => 'pln',
            'kind' => 'prepaid',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $service = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $category->id,
            'category' => 'PLN',
            'code' => 'pln20',
            'name' => 'Token PLN 20.000',
            'kind' => 'prepaid',
            'price_basic' => 20000,
            'sell_price' => 20500,
            'status' => 'available',
            'is_active' => true,
        ]);

        return [$category, $service];
    }

    private function configureDigiflazzTest(string $username = 'testuser', string $apiKey = 'testprodkey'): void
    {
        config([
            'digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'digiflazz.mode' => 'production',
            'digiflazz.allow_production' => true,
            'digiflazz.pricelist_credentials' => 'production',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.credentials.production.username' => $username,
            'digiflazz.credentials.production.api_key' => $apiKey,
        ]);
    }

    public function test_digiflazz_client_inquiry_pln_sends_valid_signature_and_parses_response(): void
    {
        $this->configureDigiflazzTest();

        Http::fake([
            'https://api.digiflazz.com/v1/inquiry-pln' => Http::response([
                'data' => [
                    'status' => 'Sukses',
                    'rc' => '00',
                    'customer_no' => '530000000001',
                    'meter_no' => '530000000001',
                    'subscriber_id' => '530000000001',
                    'name' => 'BUDI SANTOSO',
                    'segment_power' => 'R1 / 000001300',
                ],
            ], 200),
        ]);

        $client = app(DigiflazzClient::class);
        $result = $client->inquiryPln('5300-0000-0001');

        $this->assertSame('BUDI SANTOSO', $result['name']);
        $this->assertSame('R1 / 000001300', $result['segment_power']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.digiflazz.com/v1/inquiry-pln'
                && $request['username'] === 'testuser'
                && $request['customer_no'] === '530000000001'
                && $request['sign'] === md5('testuser' . 'testprodkey' . '530000000001');
        });
    }

    public function test_cek_id_pln_returns_customer_data_and_caches_server_side(): void
    {
        $this->seedPlnCategoryAndService();
        $this->configureDigiflazzTest();
        Cache::flush();

        Http::fake([
            'https://api.digiflazz.com/v1/inquiry-pln' => Http::response([
                'data' => [
                    'status' => 'Sukses',
                    'rc' => '00',
                    'customer_no' => '530000000001',
                    'meter_no' => '530000000001',
                    'subscriber_id' => '530000000001',
                    'name' => 'SITI RAHMAWATI',
                    'segment_power' => 'R1M / 900VA',
                ],
            ], 200),
        ]);

        $response = $this->postJson('/produk/pln/cek-id', [
            'target' => '530000000001',
        ]);

        $response->assertOk()
            ->assertJson([
                'found' => true,
                'nickname' => 'SITI RAHMAWATI',
                'pln' => [
                    'customer_no' => '530000000001',
                    'meter_no' => '530000000001',
                    'subscriber_id' => '530000000001',
                    'name' => 'SITI RAHMAWATI',
                    'segment_power' => 'R1M / 900VA',
                ],
            ]);

        $cached = PlnInquiryCache::get('530000000001');
        $this->assertNotNull($cached);
        $this->assertSame('SITI RAHMAWATI', $cached['name']);
    }

    public function test_cek_id_pln_returns_not_found_when_digiflazz_fails(): void
    {
        $this->seedPlnCategoryAndService();
        $this->configureDigiflazzTest();
        Cache::flush();

        Http::fake([
            'https://api.digiflazz.com/v1/inquiry-pln' => Http::response([
                'data' => [
                    'status' => 'Gagal',
                    'rc' => '02',
                    'message' => 'Transaksi Gagal',
                    'customer_no' => '530000000099',
                ],
            ], 200),
        ]);

        $response = $this->postJson('/produk/pln/cek-id', [
            'target' => '530000000099',
        ]);

        $response->assertOk()
            ->assertJson([
                'found' => false,
            ]);

        $this->assertNull(PlnInquiryCache::get('530000000099'));
    }

    public function test_cek_id_pln_rejects_invalid_meter_format(): void
    {
        $this->seedPlnCategoryAndService();

        $response = $this->postJson('/produk/pln/cek-id', [
            'target' => '12345',
        ]);

        $response->assertOk()
            ->assertJson([
                'found' => false,
            ]);
    }

    public function test_cek_id_pln_handles_provider_unavailable_safely(): void
    {
        $this->seedPlnCategoryAndService();
        $this->configureDigiflazzTest('secretuser', 'secretkey123');

        Http::fake([
            'https://api.digiflazz.com/v1/inquiry-pln' => Http::response([], 500),
        ]);

        $response = $this->postJson('/produk/pln/cek-id', [
            'target' => '530000000001',
        ]);

        $response->assertStatus(422);
        $this->assertStringNotContainsString('secretuser', $response->getContent());
        $this->assertStringNotContainsString('secretkey123', $response->getContent());
    }

    public function test_checkout_pln_is_rejected_without_server_side_inquiry(): void
    {
        [, $service] = $this->seedPlnCategoryAndService();
        $this->configureDigiflazzTest();
        Cache::flush();

        $account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'ALIGO TEST',
            'is_active' => true,
        ]);

        $response = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '530000000001',
            'payment_group' => 'manual_transfer',
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '081234567890',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['target']);
    }

    public function test_checkout_pln_is_rejected_when_target_changes_after_inquiry(): void
    {
        [, $service] = $this->seedPlnCategoryAndService();
        $this->configureDigiflazzTest();
        Cache::flush();

        $account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'ALIGO TEST',
            'is_active' => true,
        ]);

        PlnInquiryCache::put('530000000001', [
            'name' => 'BUDI SANTOSO',
            'meter_no' => '530000000001',
            'subscriber_id' => '530000000001',
            'segment_power' => 'R1 / 1300VA',
        ]);

        $response = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '530000000002',
            'payment_group' => 'manual_transfer',
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '081234567890',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['target']);
    }
}
