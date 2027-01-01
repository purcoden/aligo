<?php

namespace Tests\Feature;

use App\Enums\FulfillmentResultType;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzCatalogSync;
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
        $this->assertSame(FulfillmentResultType::STATUS_ONLY, $mapping->resolve($tapcashSvc)->type); // TAPCASH #65 sudah dihapus dari config aktif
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
        $this->assertSame(3950, $wetvSell); // 3877 + Rp70 = 3947 -> ceil10 = 3950
        $this->assertGreaterThan(12510, $vidioSell);
        $this->assertGreaterThan(3877, $wetvSell);
    }

    public function test_digiflazz_sync_does_not_exclude_or_deactivate_14_vidio_skus_while_preserving_other_exclusions(): void
    {
        $vidioSkus = [
            ['pre37483046', 'Vidio Paket Streaming Basic 30 Hari', 12510],
            ['pre37483047', 'Vidio Paket Streaming Lite 30 Hari', 22510],
            ['pre37481333', 'Vidio Platinum 30 Hari', 38000],
            ['pre37483048', 'Vidio Platinum Extra 30 Hari', 58275],
            ['pre37483049', 'Vidio Ultimate Mobile 30 Hari', 88190],
            ['pre37483050', 'Vidio Platinum 3 Bulan', 95957],
            ['pre37483051', 'Vidio Platinum Extra 3 Bulan', 137400],
            ['pre37483052', 'Vidio Ultimate All Screen 30 Hari', 156710],
            ['pre37483053', 'Vidio Ultimate Mobile 3 Bulan', 211950],
            ['pre37483054', 'Vidio Platinum 1 Tahun', 289900],
            ['pre37483055', 'Vidio Ultimate All Screen 3 Bulan', 375530],
            ['pre37483056', 'Vidio Platinum Extra 1 Tahun', 418278],
            ['pre37483057', 'Vidio Ultimate Mobile 1 Tahun', 639790],
            ['pre37483058', 'Vidio Ultimate All Screen 1 Tahun', 1222600],
        ];

        $cat = ServiceCategory::create([
            'name' => 'Vidio',
            'label' => 'Vidio',
            'slug' => 'vidio',
            'kind' => VipService::KIND_PREPAID,
            'input_type' => 'phone',
            'is_active' => true,
        ]);

        $providerItems = [];
        foreach ($vidioSkus as [$code, $name, $cost]) {
            $this->assertFalse(DigiflazzCatalogSync::isExcludedProduct($name, 'Vidio', $code));
            $sell = ProgressivePricing::calculateSellPrice($cost, 'vidio');
            VipService::create([
                'provider' => VipService::PROVIDER_DIGIFLAZZ,
                'service_category_id' => $cat->id,
                'kind' => VipService::KIND_PREPAID,
                'category' => 'Vidio',
                'provider_category' => 'Streaming',
                'code' => $code,
                'name' => $name,
                'price_basic' => $cost,
                'price_premium' => $cost,
                'price_special' => $cost,
                'sell_price' => $sell,
                'margin_type' => 'flat',
                'margin_value' => $sell - $cost,
                'status' => 'available',
                'is_active' => true,
                'unlimited_stock' => true,
            ]);
            $providerItems[] = [
                'product_name' => $name,
                'category' => 'Streaming',
                'brand' => 'Vidio',
                'type' => 'Umum',
                'seller_name' => 'Si***',
                'price' => $cost,
                'buyer_sku_code' => $code,
                'buyer_product_status' => true,
                'seller_product_status' => true,
                'unlimited_stock' => true,
                'stock' => 0,
                'multi' => true,
                'start_cut_off' => '00:00',
                'end_cut_off' => '00:00',
                'desc' => 'Aktivasi Vidio',
            ];
        }

        // Aturan pengecualian brand/SKU lain tetap utuh
        $this->assertTrue(DigiflazzCatalogSync::isExcludedProduct('Spotify Premium 1 Bulan', 'Spotify', 'spot1'));
        $this->assertTrue(DigiflazzCatalogSync::isExcludedProduct('UniPin Voucher 10k', 'UniPin', 'up10'));
        $this->assertTrue(DigiflazzCatalogSync::isExcludedProduct('Pertamina Gas 20k', 'Pertamina Gas', 'pertagas20'));

        // Simulasikan DigiflazzCatalogSync::apply() dengan data mock 14 SKU Vidio
        $sync = app(DigiflazzCatalogSync::class);
        $plan = $sync->plan($providerItems);
        $sync->apply($plan);

        $synced = VipService::where('service_category_id', $cat->id)->get();
        $this->assertCount(14, $synced);
        foreach ($synced as $s) {
            $this->assertTrue($s->is_active, "SKU {$s->code} harus tetap aktif setelah sync");
            $this->assertSame('available', $s->status);
            $this->assertSame('flat', $s->margin_type);
            $this->assertNotSame('excluded_product', data_get($s->meta, 'manual_deactivated'));
            $this->assertSame(
                ProgressivePricing::calculateSellPrice((int) $s->price_basic, 'vidio'),
                (int) $s->sell_price
            );
        }
    }
}
