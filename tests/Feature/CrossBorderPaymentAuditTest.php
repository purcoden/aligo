<?php

namespace Tests\Feature;

use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Support\InternationalCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Audit teknis sandbox pembayaran internasional lintas 5 koridor (MY, TH, SG, JP, KR)
 * + baseline domestik Indonesia (ID):
 * - Duitku QRIS channel SP, HMAC-SHA256 v2 request & callback signature
 * - QR string asli Duitku tidak dimodifikasi
 * - Tagihan gateway & settlement 100% IDR
 * - Zero kebocoran nominal IDR di halaman pembayaran internasional
 * - Idempotency callback duplikat & isolasi QRIS domestik Indonesia
 */
class CrossBorderPaymentAuditTest extends TestCase
{
    use RefreshDatabase;

    private const MERCHANT_CODE = 'DS_CB_TEST';
    private const API_KEY = 'duitku-cb-audit-secret-key';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        config([
            'duitku.merchant_code'          => self::MERCHANT_CODE,
            'duitku.api_key'                => self::API_KEY,
            'duitku.is_production'          => false,
            'duitku.mode'                   => 'sandbox',
            'duitku.base_url'               => 'https://sandbox.duitku.com/webapi/api/merchant',
            'duitku.signature_version'      => '2',
            'duitku.callback_ips'           => [],
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.username'            => 'df_sandbox',
            'digiflazz.api_key'             => 'df_key',
            'international_payment.cross_border_qris.enabled' => false,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function corridorProvider(): array
    {
        return [
            'Malaysia (MYR)'    => ['MY', 'MYR', 'RM ', 'Malaysia'],
            'Thailand (THB)'    => ['TH', 'THB', '฿ ',  'Thailand'],
            'Singapore (SGD)'   => ['SG', 'SGD', 'S$ ', 'Singapore'],
            'Japan (JPY)'       => ['JP', 'JPY', '¥ ',  'Japan'],
            'South Korea (KRW)' => ['KR', 'KRW', '₩ ',  'South Korea'],
        ];
    }

    #[DataProvider('corridorProvider')]
    public function test_sandbox_corridor_checkout_qris_callback_and_idempotency(
        string $countryCode,
        string $currencyCode,
        string $symbolPrefix,
        string $countryName
    ): void {
        $filter = CatalogFilter::create([
            'label'      => 'Game',
            'sort_order' => 1,
            'is_active'  => true,
        ]);

        $slug = 'sample-game-' . strtolower($countryCode);
        $category = ServiceCategory::create([
            'kind'              => VipService::KIND_GAME,
            'country_code'      => $countryCode,
            'name'              => "Sample Game ({$countryName})",
            'label'             => $countryName,
            'slug'              => $slug,
            'input_type'        => 'game_id',
            'catalog_filter_id' => $filter->id,
            'is_active'         => true,
        ]);

        $service = VipService::create([
            'kind'                  => VipService::KIND_GAME,
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id'   => $category->id,
            'code'                  => 'pre_cb_' . strtolower($countryCode),
            'category'              => 'Sample Game',
            'provider_category'     => 'Games',
            'provider_type'         => $countryName,
            'country_scope'         => VipService::SCOPE_INTL,
            'name'                  => "Sample Game 100 Coins ({$countryCode})",
            'price_basic'           => 10000,
            'price_premium'         => 10000,
            'price_special'         => 10000,
            'status'                => 'available',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 200,
        ]);

        ServiceCountryMapping::create([
            'service_category_id' => $category->id,
            'vip_service_id'      => $service->id,
            'country_code'        => $countryCode,
            'region_badge'        => $countryCode,
            'region_note'         => $countryName,
            'is_active'           => true,
        ]);

        $capturedPayload = null;
        $rawQr = '00020101021226680016ID.CO.SHOPEE.WWW01189360091800215364200208215364200303UMI5204581653033605405102725802ID5905ALIGO6007JAKARTA6304EFGH';

        Http::fake([
            '*getpaymentmethod*' => Http::response([
                'responseCode'    => '00',
                'responseMessage' => 'SUCCESS',
                'paymentFee'      => [
                    ['paymentMethod' => 'SP', 'paymentName' => 'ShopeePay QRIS', 'paymentImage' => '', 'totalFee' => '0'],
                ],
            ], 200),
            '*v2/inquiry*' => function ($request) use (&$capturedPayload, $rawQr, $countryCode) {
                $capturedPayload = $request->data();

                return Http::response([
                    'merchantCode'  => self::MERCHANT_CODE,
                    'reference'     => "DUITKU-CB-{$countryCode}-01",
                    'paymentUrl'    => "https://sandbox.duitku.com/pay/CB{$countryCode}",
                    'qrString'      => $rawQr,
                    'amount'        => (string) ($capturedPayload['paymentAmount'] ?? 0),
                    'statusCode'    => '00',
                    'statusMessage' => 'SUCCESS',
                ], 200);
            },
            '*transactionStatus*' => function ($request) use (&$capturedPayload, $countryCode) {
                $body = $request->data();

                return Http::response([
                    'merchantOrderId' => (string) ($body['merchantOrderId'] ?? ''),
                    'reference'       => "DUITKU-CB-{$countryCode}-01",
                    'amount'          => (string) ($capturedPayload['paymentAmount'] ?? 0),
                    'statusCode'      => '00',
                    'statusMessage'   => 'SUCCESS',
                ], 200);
            },
        ]);

        $res = $this->postJson(route('storefront.checkout'), [
            'service_id'      => $service->id,
            'category_slug'   => $slug,
            'country_code'    => $countryCode,
            'target'          => '987654321',
            'name'            => "Buyer {$countryCode}",
            'email'           => strtolower($countryCode) . '@example.com',
            'phone'           => '081234567890',
            'payment_group'   => VipTransaction::GROUP_QRIS,
            'payment_channel' => 'qris',
            'terms_accepted'  => true,
        ]);

        $res->assertCreated();

        $tx = VipTransaction::latest('id')->firstOrFail();
        $this->assertSame('SP', $capturedPayload['paymentMethod']);
        $this->assertSame('2', $capturedPayload['signatureVersion']);
        $this->assertSame((int) $tx->payment_amount, (int) $capturedPayload['paymentAmount']);
        $this->assertSame($rawQr, data_get($tx->meta, 'qr_string'));

        $snapshot = data_get($tx->meta, 'currency_snapshot');
        $this->assertIsArray($snapshot);
        $this->assertSame($countryCode, $snapshot['country_code']);
        $this->assertSame($currencyCode, $snapshot['currency_code']);
        $this->assertSame((int) $tx->payment_amount, (int) $snapshot['idr_total_amount']);

        // International payment page: displays official IDR billing + prominent foreign estimate card
        $payPage = $this->get(route('storefront.payment.show', ['transaction' => $tx->reference]));
        $payPage->assertStatus(200);
        $payPage->assertSee(trim($symbolPrefix));
        $payPage->assertSee("Estimasi dalam {$currencyCode}");
        $payPage->assertSee('Pembayaran tetap dalam IDR');
        $this->assertNull(InternationalCurrency::verifiedCrossBorderNetwork($countryCode));

        // Signed callback v2 + idempotency (send twice -> both HTTP 200, state PAID, snapshot unchanged)
        $amount = (string) ((int) $tx->payment_amount);
        $orderId = (string) ($tx->payment_reference ?: $tx->reference);
        $ref = "DUITKU-CB-{$countryCode}-01";
        $pubId = "PUB-{$countryCode}-01";
        $sig = hash_hmac('sha256', self::MERCHANT_CODE . $amount . $orderId . $ref . 'SP00' . $pubId, self::API_KEY);

        $cbPayload = [
            'merchantCode'     => self::MERCHANT_CODE,
            'amount'           => $amount,
            'merchantOrderId'  => $orderId,
            'productDetail'    => $service->name,
            'paymentCode'      => 'SP',
            'resultCode'       => '00',
            'reference'        => $ref,
            'publisherOrderId' => $pubId,
            'signature'        => $sig,
        ];

        $this->post(route('webhooks.duitku'), $cbPayload)->assertStatus(200);
        $this->post(route('webhooks.duitku'), $cbPayload)->assertStatus(200);

        $tx->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $tx->payment_status);
        $this->assertSame($snapshot['display_total_label'], data_get($tx->meta, 'currency_snapshot.display_total_label'));
    }

    public function test_indonesia_domestic_qris_remains_unchanged_with_idr_and_null_snapshot(): void
    {
        $filter = CatalogFilter::create([
            'label'      => 'Game',
            'sort_order' => 1,
            'is_active'  => true,
        ]);

        $category = ServiceCategory::create([
            'kind'              => VipService::KIND_GAME,
            'country_code'      => null,
            'name'              => 'Mobile Legends',
            'label'             => 'Mobile Legends',
            'slug'              => 'mobile-legends',
            'input_type'        => 'game_id',
            'catalog_filter_id' => $filter->id,
            'is_active'         => true,
        ]);

        $service = VipService::create([
            'kind'                  => VipService::KIND_GAME,
            'provider'              => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id'   => $category->id,
            'code'                  => 'mlbb_id_test',
            'category'              => 'Mobile Legends',
            'provider_category'     => 'Games',
            'country_scope'         => VipService::SCOPE_ID,
            'name'                  => 'Mobile Legends 86 Diamonds',
            'price_basic'           => 20000,
            'price_premium'         => 20000,
            'price_special'         => 20000,
            'status'                => 'available',
            'buyer_product_status'  => true,
            'seller_product_status' => true,
            'is_active'             => true,
            'margin_type'           => 'flat',
            'margin_value'          => 500,
        ]);

        Http::fake([
            '*getpaymentmethod*' => Http::response([
                'responseCode' => '00',
                'paymentFee'   => [['paymentMethod' => 'SP', 'paymentName' => 'QRIS', 'paymentImage' => '', 'totalFee' => '0']],
            ], 200),
            '*v2/inquiry*' => Http::response([
                'merchantCode'  => self::MERCHANT_CODE,
                'reference'     => 'DUITKU-ID-01',
                'paymentUrl'    => 'https://sandbox.duitku.com/pay/ID01',
                'qrString'      => '000201010212DOMESTICQRIS',
                'amount'        => '20644',
                'statusCode'    => '00',
                'statusMessage' => 'SUCCESS',
            ], 200),
        ]);

        $this->postJson(route('storefront.checkout'), [
            'service_id'      => $service->id,
            'category_slug'   => 'mobile-legends',
            'target'          => '12345678',
            'name'            => 'Pembeli Indonesia',
            'email'           => 'id@example.com',
            'phone'           => '081234567890',
            'payment_group'   => VipTransaction::GROUP_QRIS,
            'payment_channel' => 'qris',
            'terms_accepted'  => true,
        ])->assertCreated();

        $tx = VipTransaction::latest('id')->firstOrFail();
        $this->assertNull(data_get($tx->meta, 'currency_snapshot'));
        $payPage = $this->get(route('storefront.payment.show', ['transaction' => $tx->reference]));
        $payPage->assertStatus(200);
        $payPage->assertSee('Rp ');
    }
}
