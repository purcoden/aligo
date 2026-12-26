<?php

namespace Tests\Feature;

use App\Enums\FulfillmentResultType;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Services\Vipayment\TransactionUpdater;
use App\Support\ProgressivePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StreamingFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_streaming_fulfillment_mapping_classifies_vidio_and_wetv_correctly(): void
    {
        $mapping = app(FulfillmentMapping::class);

        $vidioDirect = new VipService(['code' => 'pre37481331', 'name' => 'Vidio Paket Streaming Basic 30 Hari', 'kind' => VipService::KIND_PREPAID]);
        $vidioAccount = new VipService(['code' => 'pre37481333', 'name' => 'Vidio Platinum 30 Hari', 'kind' => VipService::KIND_PREPAID]);
        $wetvCoins = new VipService(['code' => 'pre37481346', 'name' => 'WeTV 25 Coins', 'kind' => VipService::KIND_PREPAID]);
        $wetvVip1b = new VipService(['code' => 'pre37481358', 'name' => 'WeTV VIP 1 Bulan', 'kind' => VipService::KIND_PREPAID]);
        $wetvVip3b = new VipService(['code' => 'pre37481359', 'name' => 'WeTV VIP 3 Bulan', 'kind' => VipService::KIND_PREPAID]);

        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($vidioDirect)->type);
        $this->assertSame(FulfillmentResultType::ACCESS, $mapping->resolve($vidioAccount)->type);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($wetvCoins)->type);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($wetvVip1b)->type);
        $this->assertSame(FulfillmentResultType::CODE, $mapping->resolve($wetvVip3b)->type);

        // Pastikan ID kategori ALIGO tidak bentrok dengan legacy FAVOR IDs
        $plnSvc = new VipService(['service_category_id' => 27, 'code' => 'pln20', 'name' => 'Token PLN 20.000', 'kind' => VipService::KIND_PREPAID]);
        $tapcashSvc = new VipService(['service_category_id' => 65, 'code' => 'pre37480908', 'name' => 'Tapcash BNI 150.000', 'kind' => VipService::KIND_PREPAID]);
        $ffSvc = new VipService(['service_category_id' => 4, 'code' => 'ff70', 'name' => 'Free Fire 70 Diamond', 'kind' => VipService::KIND_GAME]);
        $isakuSvc = new VipService(['service_category_id' => 66, 'code' => 'pre37480922', 'name' => 'i.saku 10.000', 'kind' => VipService::KIND_PREPAID]);
        $hokSvc = new VipService(['service_category_id' => 22, 'code' => 'hok16', 'name' => 'Honor of Kings 16 Tokens', 'kind' => VipService::KIND_GAME]);

        $this->assertSame(FulfillmentResultType::TOKEN, $mapping->resolve($plnSvc)->type);
        $this->assertSame(FulfillmentResultType::ASSISTED, $mapping->resolve($tapcashSvc)->type);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($ffSvc)->type);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($isakuSvc)->type);
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($hokSvc)->type);
    }

    public function test_streaming_automatic_fulfillment_for_voucher_and_direct_activation_with_idempotency(): void
    {
        Mail::fake();

        $wetvCat = ServiceCategory::create([
            'name' => 'WeTV',
            'label' => 'WeTV',
            'slug' => 'wetv',
            'kind' => VipService::KIND_PREPAID,
            'input_type' => 'game_id',
            'is_active' => true,
        ]);

        $vipSvc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $wetvCat->id,
            'category' => 'WeTV',
            'provider_category' => 'Streaming',
            'code' => 'pre37481359',
            'name' => 'WeTV VIP 3 Bulan',
            'kind' => VipService::KIND_PREPAID,
            'price_basic' => 98160,
            'sell_price' => ProgressivePricing::calculateSellPrice(98160, 'wetv'),
            'status' => 'available',
            'is_active' => true,
        ]);

        $tx = VipTransaction::create([
            'reference' => 'ALG-STREAM-001',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_PREPAID,
            'vip_service_id' => $vipSvc->id,
            'service_code' => $vipSvc->code,
            'service_name' => $vipSvc->name,
            'target' => '081234567890',
            'quantity' => 1,
            'cost_price' => 98160,
            'sell_price' => $vipSvc->sell_price,
            'payment_amount' => $vipSvc->sell_price,
            'status' => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at' => now(),
            'customer_name' => 'Achmad Gozali',
            'customer_email' => 'buyer@example.com',
        ]);

        $updater = app(TransactionUpdater::class);

        // 1. Pending/processing -> 0 email
        $tx = $updater->apply($tx, ['status' => 'processing', 'trxid' => 'DF-STR-1', 'note' => 'Diproses']);
        Mail::assertNothingSent();

        // 2. Success with voucher SN -> 1 email, otomatis recorded & presenter locked for non-owner
        $tx = $updater->apply($tx, ['status' => 'success', 'trxid' => 'DF-STR-1', 'note' => 'Kode Voucher: WETV-VIP3-9X8K-4M2P']);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);

        // 3. Duplicate webhook -> tetap 1 email (idempotent)
        $updater->apply($tx->fresh(), ['status' => 'success', 'trxid' => 'DF-STR-1', 'note' => 'Kode Voucher: WETV-VIP3-9X8K-4M2P']);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);

        $presenter = app(CustomerFulfillmentPresenter::class);
        $lockedView = $presenter->present($tx->fresh(), false);
        $ownerView = $presenter->present($tx->fresh(), true);

        $this->assertTrue($lockedView['locked']);
        $this->assertFalse($lockedView['available']);
        $this->assertFalse($ownerView['locked']);
        $this->assertTrue($ownerView['available']);
        $this->assertSame('CODE', $ownerView['type']);
    }

    public function test_streaming_progressive_pricing_produces_positive_margin(): void
    {
        $vidioSell = ProgressivePricing::calculateSellPrice(12510, 'vidio');
        $wetvSell = ProgressivePricing::calculateSellPrice(3877, 'wetv');

        $this->assertSame(12900, $vidioSell);
        $this->assertSame(3980, $wetvSell);
        $this->assertGreaterThan(12510, $vidioSell);
        $this->assertGreaterThan(3877, $wetvSell);
    }
}
