<?php

namespace Tests\Feature;

use App\Console\Commands\SyncInternationalDeltaForceMyCommand;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InternationalDeltaForceMyGoLiveTest extends TestCase
{
    use RefreshDatabase;

    private function seedSevenDeltaForceMySkus(): void
    {
        CatalogFilter::create([
            'label'      => 'Game',
            'sort_order' => 1,
            'is_active'  => true,
        ]);

        // Existing Indonesia category that must NEVER be touched
        ServiceCategory::create([
            'kind'         => VipService::KIND_GAME,
            'country_code' => null,
            'name'         => 'Delta Force',
            'label'        => 'Delta Force',
            'slug'         => 'delta-force',
            'input_type'   => 'game_id',
            'is_active'    => true,
        ]);

        $modals = [
            'pre37636779' => ['Delta Force - 19 (18+1) Delta Coins - Garena (MY)', 4922],
            'pre37636782' => ['Delta Force - 62 (60+2) Delta Coins - Garena (MY)', 16863],
            'pre37636785' => ['Delta Force - 474 (420+54) Delta Coins - Garena (MY)', 116350],
            'pre37636787' => ['Delta Force - 772 (680+92) Delta Coins - Garena (MY)', 165595],
            'pre37636790' => ['Delta Force - 2032 (1680+352) Delta Coins - Garena (MY)', 413625],
            'pre37636792' => ['Delta Force - 4049 (3280+769) Delta Coins - Garena (MY)', 828852],
            'pre37636794' => ['Delta Force - 8295 (6480+1815) Delta Coins - Garena (MY)', 1657772],
        ];

        foreach ($modals as $code => [$name, $modal]) {
            VipService::create([
                'kind'                  => VipService::KIND_GAME,
                'provider'              => VipService::PROVIDER_DIGIFLAZZ,
                'code'                  => $code,
                'category'              => 'Delta Force',
                'provider_category'     => 'Games',
                'provider_type'         => 'Malaysia',
                'country_scope'         => VipService::SCOPE_INTL,
                'name'                  => $name,
                'price_basic'           => $modal,
                'price_premium'         => $modal,
                'price_special'         => $modal,
                'status'                => 'available',
                'buyer_product_status'  => true,
                'seller_product_status' => true,
                'is_active'             => false,
                'margin_type'           => 'flat',
                'margin_value'          => 0,
            ]);
        }
    }

    public function test_sync_command_is_idempotent_preserves_indonesia_and_matches_progressive_pricing(): void
    {
        $this->seedSevenDeltaForceMySkus();

        // Dry run makes no changes
        $this->artisan('international:sync-delta-force-my')->assertExitCode(0);
        $this->assertDatabaseMissing('service_categories', ['slug' => SyncInternationalDeltaForceMyCommand::CATEGORY_SLUG]);

        // Run twice to prove idempotency
        $this->artisan('international:sync-delta-force-my --apply')->assertExitCode(0);
        $this->artisan('international:sync-delta-force-my --apply')->assertExitCode(0);

        $cat = ServiceCategory::where('slug', SyncInternationalDeltaForceMyCommand::CATEGORY_SLUG)->first();
        $this->assertNotNull($cat);
        $this->assertSame('MY', $cat->country_code);
        $this->assertSame('game_id', $cat->input_type);
        $this->assertTrue($cat->is_active);

        // Indonesia Delta Force untouched
        $idCat = ServiceCategory::where('slug', 'delta-force')->first();
        $this->assertNotNull($idCat);
        $this->assertNull($idCat->country_code);

        // Exact 7 mappings & 0 ProgressivePricing mismatches
        $this->assertSame(7, ServiceCountryMapping::where('service_category_id', $cat->id)->where('is_active', true)->count());

        $services = VipService::whereIn('code', SyncInternationalDeltaForceMyCommand::WHITELIST_SKUS)->get();
        $this->assertCount(7, $services);
        foreach ($services as $svc) {
            $expected = ProgressivePricing::calculateSellPrice((int) $svc->price_basic, 'game');
            $this->assertSame('flat', $svc->margin_type);
            $this->assertSame($expected, (int) $svc->sell_price);
            $this->assertTrue($svc->is_active);
            $this->assertSame(VipService::SCOPE_INTL, $svc->country_scope);
        }
    }

    public function test_sandbox_checkout_payment_page_and_duitku_callback_end_to_end(): void
    {
        $this->seedSevenDeltaForceMySkus();
        $this->artisan('international:sync-delta-force-my --apply')->assertExitCode(0);

        Queue::fake();

        config([
            'duitku.merchant_code'          => 'DS_TEST',
            'duitku.api_key'                => 'test_secret_key_123',
            'duitku.is_production'          => false,
            'duitku.mode'                   => 'sandbox',
            'duitku.signature_version'      => '2',
            'duitku.callback_ips'           => [],
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.username'            => 'testuser',
            'digiflazz.api_key'             => 'testkey',
        ]);

        $capturedAmount = null;
        Http::fake([
            '*v2/inquiry*' => function ($request) use (&$capturedAmount) {
                $body = $request->data();
                $capturedAmount = (int) ($body['paymentAmount'] ?? 0);

                return Http::response([
                    'merchantCode'  => 'DS_TEST',
                    'reference'     => 'DUITKU-TEST-MY-001',
                    'paymentUrl'    => 'https://sandbox.duitku.com/pay/TEST001',
                    'qrString'      => '00020101021226680016ID.CO.SHOPEE.WWW01189360091800215364200208215364200303UMI520458165303360540450665802ID5905ALIGO6007JAKARTA6304ABCD',
                    'amount'        => (string) $capturedAmount,
                    'statusCode'    => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
            '*transactionStatus*' => function ($request) use (&$capturedAmount) {
                $body = $request->data();

                return Http::response([
                    'merchantOrderId' => (string) ($body['merchantOrderId'] ?? ''),
                    'reference'       => 'DUITKU-TEST-MY-001',
                    'amount'          => (string) $capturedAmount,
                    'statusCode'      => '00',
                    'statusMessage'   => 'SUCCESS',
                ], 200);
            },
        ]);

        $svc = VipService::where('code', 'pre37636779')->firstOrFail();

        $response = $this->postJson(route('storefront.checkout'), [
            'service_id'      => $svc->id,
            'category_slug'   => SyncInternationalDeltaForceMyCommand::CATEGORY_SLUG,
            'country_code'    => 'MY',
            'target'          => '1234567890',
            'name'            => 'Buyer Malaysia',
            'email'           => 'buyer.my@example.com',
            'phone'           => '081234567890',
            'payment_group'   => VipTransaction::GROUP_QRIS,
            'payment_channel' => 'qris',
            'terms_accepted'  => true,
        ]);

        $response->assertCreated();
        $tx = VipTransaction::latest('id')->first();
        $this->assertNotNull($tx);
        $this->assertSame('MY', data_get($tx->meta, 'currency_snapshot.country_code'));
        $this->assertSame(5000, (int) $tx->sell_price); // 4926 + Rp70 = 4996 -> ceil10 = 5000
        $this->assertSame((int) $tx->payment_amount, $capturedAmount);

        $snapshot = $tx->meta['currency_snapshot'] ?? null;
        $this->assertIsArray($snapshot);
        $this->assertSame('MYR', $snapshot['currency_code']);
        $this->assertSame((int) $tx->payment_amount, (int) $snapshot['idr_total_amount']);

        // Payment page shows official IDR total + MYR informational estimate
        $payPage = $this->get(route('storefront.payment.show', ['transaction' => $tx->reference]));
        $payPage->assertStatus(200);
        $payPage->assertSee('data-estimate-currency="MYR"', false);
        $payPage->assertSee('RM');
        $payPage->assertDontSee('Tagihan Gateway (IDR)');

        // Signed Duitku callback (HMAC-SHA256 v2) marks payment paid without altering currency_snapshot
        $merchantCode = 'DS_TEST';
        $apiKey = 'test_secret_key_123';
        $amount = (string) ((int) $tx->payment_amount);
        $merchantOrderId = (string) ($tx->payment_reference ?: $tx->reference);
        $reference = 'DUITKU-TEST-MY-001';
        $paymentCode = 'SP';
        $resultCode = '00';
        $publisherOrderId = 'PUB-MY-001';
        $signature = hash_hmac(
            'sha256',
            $merchantCode . $amount . $merchantOrderId . $reference . $paymentCode . $resultCode . $publisherOrderId,
            $apiKey
        );

        $cb = $this->post(route('webhooks.duitku'), [
            'merchantCode'     => $merchantCode,
            'amount'           => $amount,
            'merchantOrderId'  => $merchantOrderId,
            'productDetail'    => $svc->name,
            'paymentCode'      => $paymentCode,
            'resultCode'       => $resultCode,
            'reference'        => $reference,
            'publisherOrderId' => $publisherOrderId,
            'signature'        => $signature,
        ]);

        $cb->assertStatus(200);
        $tx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame($snapshot['display_total_label'], $tx->meta['currency_snapshot']['display_total_label']);
        $this->assertSame($snapshot['idr_total_amount'], $tx->meta['currency_snapshot']['idr_total_amount']);
    }
}
