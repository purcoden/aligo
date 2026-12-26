<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Support\PlnPostpaidInquiryCache;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlnPostpaidTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlnPostpaid(): array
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
            'code' => 'post816850',
            'name' => 'Bayar Tagihan Listrik PLN Pascabayar',
            'kind' => VipService::KIND_PREPAID,
            'price_basic' => 2000,
            'sell_price' => 2500,
            'status' => 'available',
            'is_active' => true,
            'meta' => ['billing_type' => 'postpaid'],
        ]);

        return [$category, $service];
    }

    private function configureDigiflazz(): void
    {
        config([
            'digiflazz.base_url' => 'https://api.digiflazz.com/v1',
            'digiflazz.mode' => 'production',
            'digiflazz.allow_production' => true,
            'digiflazz.allow_production_transactions' => true,
            'digiflazz.pricelist_credentials' => 'production',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.pln_postpaid_sku' => 'post816850',
            'digiflazz.credentials.production.username' => 'testuser',
            'digiflazz.credentials.production.api_key' => 'testprodkey',
        ]);
    }

    public function test_inquiry_postpaid_success_calculates_progressive_pricing_and_hides_internal_margin(): void
    {
        $this->seedPlnPostpaid();
        $this->configureDigiflazz();
        Cache::flush();

        // Modal aktual Digiflazz Rp152.500 (tagihan Rp150.000 + admin Rp2.500).
        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'ref_id' => 'PLNP-TEST-001',
                    'customer_no' => '530000000001',
                    'customer_name' => 'AHMAD WIJAYA',
                    'buyer_sku_code' => 'post816850',
                    'admin' => 2500,
                    'price' => 152500,
                    'selling_price' => 152500,
                    'status' => 'Sukses',
                    'rc' => '00',
                    'desc' => [
                        'tarif' => 'R1',
                        'daya' => '1300',
                        'detail' => [
                            ['periode' => '202612', 'nilai_tagihan' => '150000'],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $expectedSell = ProgressivePricing::calculateSellPrice(152500, 'pln');
        $this->assertGreaterThan(152500, $expectedSell);

        $response = $this->postJson('/produk/pln/cek-tagihan', [
            'target' => '530000000001',
        ]);

        $response->assertOk()
            ->assertJson([
                'found' => true,
                'has_bill' => true,
                'bill' => [
                    'customer_name' => 'AHMAD WIJAYA',
                    'customer_no' => '530000000001',
                    'period' => '202612',
                    'segment_power' => 'R1 / 1300VA',
                    'bill_amount' => 150000,
                    'admin_fee' => $expectedSell - 150000,
                    'total_amount' => $expectedSell,
                ],
            ]);

        // Pastikan modal dan margin internal TIDAK bocor ke response frontend.
        $this->assertArrayNotHasKey('cost_price', $response->json('bill'));
        $this->assertArrayNotHasKey('margin', $response->json('bill'));

        // Pastikan cache server-side menyimpan ref_id dan rincian modal/margin.
        $cached = PlnPostpaidInquiryCache::get('530000000001');
        $this->assertNotNull($cached);
        $this->assertSame('PLNP-TEST-001', $cached['ref_id']);
        $this->assertSame(152500, $cached['cost_price']);
        $this->assertSame($expectedSell, $cached['sell_price']);
        $this->assertSame($expectedSell - 152500, $cached['margin']);
    }

    public function test_inquiry_postpaid_rejects_invalid_number_format(): void
    {
        $this->seedPlnPostpaid();

        $response = $this->postJson('/produk/pln/cek-tagihan', [
            'target' => '12345',
        ]);

        $response->assertOk()
            ->assertJson([
                'found' => false,
                'has_bill' => false,
            ]);
    }

    public function test_inquiry_postpaid_handles_no_bill_available(): void
    {
        $this->seedPlnPostpaid();
        $this->configureDigiflazz();
        Cache::flush();

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'status' => 'Gagal',
                    'rc' => '01',
                    'message' => 'Tagihan sudah terbayar / lunas',
                ],
            ], 200),
        ]);

        $response = $this->postJson('/produk/pln/cek-tagihan', [
            'target' => '530000000002',
        ]);

        $response->assertOk()
            ->assertJson([
                'found' => false,
                'has_bill' => false,
                'no_bill' => true,
            ]);
    }

    public function test_inquiry_postpaid_handles_provider_failure_safely(): void
    {
        $this->seedPlnPostpaid();
        $this->configureDigiflazz();
        Cache::flush();

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([], 500),
        ]);

        $response = $this->postJson('/produk/pln/cek-tagihan', [
            'target' => '530000000003',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'found' => false,
                'has_bill' => false,
            ]);
        $this->assertStringNotContainsString('testprodkey', $response->getContent());
    }

    public function test_expired_inquiry_and_changed_number_are_rejected_at_checkout(): void
    {
        [, $service] = $this->seedPlnPostpaid();
        $this->configureDigiflazz();
        Cache::flush();

        $account = ManualTransferAccount::create([
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'ALIGO TEST',
            'is_active' => true,
        ]);

        // 1. Checkout tanpa inquiry -> 422
        $res1 = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '530000000001',
            'payment_group' => 'manual_transfer',
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'phone' => '081234567890',
        ]);
        $res1->assertStatus(422)->assertJsonValidationErrors(['target']);

        // 2. Inquiry untuk nomor A, checkout untuk nomor B -> 422
        PlnPostpaidInquiryCache::put('530000000001', [
            'ref_id' => 'PLNP-A',
            'buyer_sku_code' => 'post816850',
            'customer_name' => 'AHMAD',
            'period' => '202612',
            'segment_power' => 'R1 / 1300VA',
            'bill_amount' => 150000,
            'admin_fee' => 2000,
            'cost_price' => 152000,
            'sell_price' => 154000,
            'margin' => 2000,
            'customer_admin' => 4000,
        ]);

        $res2 = $this->postJson('/checkout', [
            'service_id' => $service->id,
            'target' => '530000000099',
            'payment_group' => 'manual_transfer',
            'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'phone' => '081234567890',
        ]);
        $res2->assertStatus(422)->assertJsonValidationErrors(['target']);

        // 3. Simulasi inquiry kedaluwarsa (valid_date berbeda / kemarin) -> ditolak
        Cache::put(PlnPostpaidInquiryCache::cacheKey('530000000001'), [
            'customer_no' => '530000000001',
            'ref_id' => 'PLNP-EXPIRED',
            'valid_date' => '2020-01-01',
            'expires_at' => now()->subMinute()->toIso8601String(),
            'sell_price' => 154000,
        ], 60);
        $this->assertNull(PlnPostpaidInquiryCache::get('530000000001'));
    }

    public function test_fulfillment_pay_pasca_uses_same_ref_id_handles_states_and_prevents_duplicates(): void
    {
        [, $service] = $this->seedPlnPostpaid();
        $this->configureDigiflazz();
        Cache::flush();

        $tx = VipTransaction::create([
            'reference' => 'ALG-PLNP-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_PREPAID,
            'vip_service_id' => $service->id,
            'service_code' => 'post816850',
            'service_name' => $service->name,
            'target' => '530000000001',
            'quantity' => 1,
            'cost_price' => 152500,
            'sell_price' => 154500,
            'payment_amount' => 154500,
            'status' => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at' => now(),
            'meta' => [
                'pln_postpaid' => [
                    'ref_id' => 'PLNP-INQ-SAME-REF',
                    'buyer_sku_code' => 'post816850',
                    'customer_name' => 'AHMAD WIJAYA',
                    'customer_no' => '530000000001',
                    'period' => '202612',
                    'bill_amount' => 150000,
                    'cost_price' => 152500,
                    'sell_price' => 154500,
                    'margin' => 2000,
                ],
            ],
        ]);

        Http::fake([
            'https://api.digiflazz.com/v1/transaction' => Http::response([
                'data' => [
                    'ref_id' => 'PLNP-INQ-SAME-REF',
                    'customer_no' => '530000000001',
                    'buyer_sku_code' => 'post816850',
                    'status' => 'Sukses',
                    'rc' => '00',
                    'sn' => 'TOKEN-SN-PASCA-999',
                    'price' => 152500,
                ],
            ], 200),
        ]);

        $fulfillment = app(DigiflazzFulfillmentService::class);
        $after1 = $fulfillment->fulfill($tx);
        $after2 = $fulfillment->fulfill($after1);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $after1->status);
        $this->assertSame('PLNP-INQ-SAME-REF', $after1->provider_ref_id);
        $this->assertSame($after1->trx_id, $after2->trx_id);

        // Pastikan hanya 1 request pay-pasca yang dikirim (anti-duplicate fulfillment).
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request['commands'] === 'pay-pasca'
                && $request['ref_id'] === 'PLNP-INQ-SAME-REF'
                && $request['buyer_sku_code'] === 'post816850'
                && $request['customer_no'] === '530000000001';
        });
    }
}
