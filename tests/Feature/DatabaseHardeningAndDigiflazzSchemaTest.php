<?php

namespace Tests\Feature;

use App\Models\ProviderBalanceLog;
use App\Models\ProviderWebhookLog;
use App\Models\ServiceCategory;
use App\Models\ServicePriceHistory;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DatabaseHardeningAndDigiflazzSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_digiflazz_tables_and_columns_exist(): void
    {
        $this->assertTrue(Schema::hasTable('provider_webhook_logs'));
        $this->assertTrue(Schema::hasTable('provider_balance_logs'));
        $this->assertTrue(Schema::hasTable('service_price_histories'));

        $this->assertTrue(Schema::hasColumns('vip_services', [
            'provider', 'provider_category', 'provider_type', 'seller_name',
            'multi', 'unlimited_stock', 'buyer_product_status', 'seller_product_status',
            'start_cut_off', 'end_cut_off',
        ]));

        $this->assertTrue(Schema::hasColumns('vip_transactions', [
            'provider', 'provider_ref_id', 'provider_rc', 'provider_sn',
            'provider_message', 'buyer_last_saldo',
        ]));

        $this->assertTrue(Schema::hasColumn('service_categories', 'provider_brand'));
    }

    public function test_composite_provider_sku_unique_and_admin_curation_excluded_from_syncable(): void
    {
        $cat = ServiceCategory::create([
            'kind' => 'game',
            'name' => 'Mobile Legends',
            'provider_brand' => 'MOBILE LEGENDS',
            'label' => 'Mobile Legends Indonesia',
            'slug' => 'mlbb-id-test',
            'is_active' => true,
        ]);

        // Kode SKU sama diperbolehkan untuk provider berbeda
        $vip = VipService::create([
            'kind' => 'game',
            'provider' => VipService::PROVIDER_VIPAYMENT,
            'service_category_id' => $cat->id,
            'code' => 'ML86',
            'category' => 'Mobile Legends',
            'name' => '86 Diamonds',
            'price_basic' => 20000,
            'margin_type' => 'flat',
            'margin_value' => 1500,
            'status' => 'available',
            'is_active' => true,
        ]);

        $digi = VipService::create([
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code' => 'ML86',
            'category' => 'MOBILE LEGENDS',
            'provider_category' => 'Games',
            'provider_type' => 'Umum',
            'seller_name' => 'Seller Resmi',
            'name' => '86 Diamonds Digiflazz',
            'price_basic' => 19500,
            'margin_type' => 'flat',
            'margin_value' => 1500,
            'status' => 'available',
            'multi' => true,
            'unlimited_stock' => true,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'start_cut_off' => '23:55',
            'end_cut_off' => '00:10',
            'is_active' => true,
        ]);

        $this->assertNotEquals($vip->id, $digi->id);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(19500, 'mobile-legends'), $digi->sell_price);

        // Duplikat pada provider yang sama harus ditolak unique constraint
        $this->expectException(QueryException::class);
        VipService::create([
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code' => 'ML86',
            'category' => 'MOBILE LEGENDS',
            'name' => 'Duplicate SKU',
            'price_basic' => 19500,
            'status' => 'available',
            'is_active' => true,
        ]);
    }

    public function test_admin_curation_fields_are_never_in_syncable(): void
    {
        foreach (['service_category_id', 'input_type', 'nominal_group', 'margin_type', 'margin_value', 'is_active'] as $curated) {
            $this->assertNotContains($curated, VipService::SYNCABLE);
        }
    }

    public function test_transaction_protects_service_deletion_keeps_price_snapshot_and_idempotent_ref_id(): void
    {
        $service = VipService::create([
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'FF70',
            'category' => 'FREE FIRE',
            'name' => '70 Diamonds',
            'price_basic' => 9500,
            'margin_type' => 'flat',
            'margin_value' => 1000,
            'status' => 'available',
            'is_active' => true,
        ]);

        $trx = VipTransaction::create([
            'reference' => 'FVR-TEST-0001',
            'kind' => 'game',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'channel' => VipTransaction::CHANNEL_WEB,
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $service->name,
            'target' => '123456789',
            'quantity' => 1,
            'cost_price' => $service->price_basic,
            'sell_price' => $service->sell_price,
            'status' => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'payment_amount' => $service->sell_price,
        ]);

        // 1. Idempotent provider_ref_id
        $ref1 = $trx->ensureProviderRefId('FVR');
        $ref2 = $trx->fresh()->ensureProviderRefId('FVR');
        $this->assertSame($ref1, $ref2);
        $this->assertNotEmpty($ref1);

        // 2. Price sync update pada service TIDAK mengubah snapshot transaksi lama
        $oldCost = $service->price_basic;
        $oldSell = $service->sell_price;
        $service->update(['price_basic' => 11000]);
        ServicePriceHistory::create([
            'vip_service_id' => $service->id,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'old_cost' => $oldCost,
            'new_cost' => 11000,
            'old_sell' => $oldSell,
            'new_sell' => $service->fresh()->sell_price,
            'synced_at' => now(),
        ]);

        $this->assertSame(9500, $trx->fresh()->cost_price);
        $this->assertSame(\App\Support\ProgressivePricing::calculateSellPrice(9500, null), $trx->fresh()->sell_price);
        $this->assertSame(1, $service->priceHistories()->count());

        // 3. Relasi log webhook & balance provider berfungsi
        ProviderWebhookLog::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'vip_transaction_id' => $trx->id,
            'ref_id' => $ref1,
            'buyer_sku_code' => 'FF70',
            'customer_no' => '123456789',
            'status' => 'Sukses',
            'rc' => '00',
            'sn' => 'SN-12345-TEST',
            'buyer_last_saldo' => 500000,
            'signature_valid' => true,
            'applied' => true,
            'payload' => ['data' => ['ref_id' => $ref1, 'status' => 'Sukses']],
        ]);

        ProviderBalanceLog::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'source' => ProviderBalanceLog::SOURCE_WEBHOOK,
            'balance_before' => 509500,
            'balance_after' => 500000,
            'vip_transaction_id' => $trx->id,
            'checked_at' => now(),
        ]);

        $this->assertSame(1, $trx->providerWebhookLogs()->count());
        $this->assertSame(1, $trx->providerBalanceLogs()->count());

        // 4. Produk yang pernah dipakai transaksi tidak boleh dihapus fisik
        $this->expectException(RuntimeException::class);
        $service->delete();
    }
}
