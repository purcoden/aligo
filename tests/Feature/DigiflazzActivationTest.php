<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\ProviderUnavailableException;
use App\Services\Vipayment\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigiflazzActivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => false,   // penjualan TERKUNCI (default produksi)
            'digiflazz.allow_production_transactions' => false,
            'vipayment.enabled' => false,
        ]);
    }

    private function category(string $name, bool $active, string $kind = 'game'): ServiceCategory
    {
        return ServiceCategory::create(['kind' => $kind, 'name' => $name, 'label' => $name, 'slug' => str($name)->slug(), 'is_active' => $active, 'sort_order' => 1, 'input_type' => 'game_id_zone']);
    }

    private function sku(ServiceCategory $c, string $code, array $over = []): VipService
    {
        return VipService::create($over + [
            'kind' => $c->kind, 'provider' => 'digiflazz', 'service_category_id' => $c->id, 'code' => $code, 'category' => $c->name,
            'name' => "Produk {$code}", 'price_basic' => 10000, 'price_premium' => 10000, 'price_special' => 10000,
            'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true,
        ]);
    }

    // ------------------------------------------------------------ aktivasi kategori

    public function test_category_activation_dry_run_then_apply_only_ready_categories(): void
    {
        $ready = $this->category('READY', false);
        $this->sku($ready, 'R1');
        $allEmpty = $this->category('EMPTY', false);
        $this->sku($allEmpty, 'E1', ['status' => 'empty']);
        $this->sku($allEmpty, 'E2', ['is_active' => false]);
        $historic = $this->category('HIST', false);   // pernah berisi produk VIPayment, dinonaktifkan admin
        $this->sku($historic, 'H1');
        VipService::create(['kind' => 'game', 'provider' => 'vipayment', 'service_category_id' => $historic->id, 'code' => 'VH', 'category' => 'HIST', 'name' => 'lama',
            'price_basic' => 1, 'status' => 'available', 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 0]);

        $this->artisan('digiflazz:categories', ['action' => 'activate', '--all' => true])->assertSuccessful();
        $this->assertFalse($ready->fresh()->is_active);   // dry-run tidak menulis

        $this->artisan('digiflazz:categories', ['action' => 'activate', '--all' => true, '--apply' => true])->assertSuccessful();

        $this->assertTrue($ready->fresh()->is_active);
        $this->assertFalse($allEmpty->fresh()->is_active);   // semua produk kosong/nonaktif: dilewati
        $this->assertFalse($historic->fresh()->is_active);   // kategori historis tidak diubah
        $this->assertSame(1, VipService::where('provider', 'vipayment')->count());
    }

    // ------------------------------------------------------------ katalog terkunci

    private function lockedFixture(): ServiceCategory
    {
        $cat = $this->category('GAME A', true);
        $this->sku($cat, 'D1', ['price_basic' => 10000]);   // jual 11.000

        return $cat;
    }

    public function test_catalog_is_displayed_while_locked_but_cannot_be_purchased(): void
    {
        $this->lockedFixture();
        $dgf = VipService::where('code', 'D1')->first();

        $this->get('/')->assertOk()->assertSee('GAME A');

        // ...tetapi backend menolak pesanan (gerbang provider terkunci).
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('belum dibuka');
        app(OrderService::class)->draft($dgf, ['target' => '12345678', 'zone' => '1234'], guardPrice: true);
    }

    // ------------------------------------------------------------ checkout terkunci

    public function test_checkout_is_locked_even_with_direct_requests_and_forged_prices(): void
    {
        Http::fake();
        $cat = $this->category('GAME A', true);
        $dgf = $this->sku($cat, 'D1');
        $account = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);

        $payload = fn (array $over = []) => $over + [
            'service_id' => $dgf->id, 'target' => '12345678', 'zone' => '1234', 'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com', 'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_channel' => 'manual_transfer',
            'manual_transfer_account_id' => $account->id,
        ];

        foreach ([$payload(), $payload(['expected_price' => 1]), $payload(['quantity' => 5])] as $body) {
            $this->postJson('/checkout', $body)->assertStatus(422);
        }

        $this->assertSame(0, VipTransaction::count());   // tidak ada pesanan yang tercipta
        Http::assertNothingSent();                       // dan tidak ada request ke provider mana pun
    }

    public function test_a_forged_paid_digiflazz_order_still_cannot_reach_the_provider_while_locked(): void
    {
        Http::fake();
        $dgf = $this->sku($this->category('GAME A', true), 'D1');
        $t = VipTransaction::create([
            'reference' => 'FORGED-1', 'vip_service_id' => $dgf->id, 'provider' => 'digiflazz', 'kind' => 'game', 'service_code' => 'D1', 'service_name' => 'x',
            'target' => '1', 'quantity' => 1, 'cost_price' => 10000, 'sell_price' => 11000, 'payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING,
        ]);

        $this->expectException(ProviderUnavailableException::class);
        try {
            app(OrderService::class)->fulfill($t);
        } finally {
            Http::assertNothingSent();
            $this->assertNull($t->fresh()->trx_id);
        }
    }

    public function test_lock_flags_default_to_closed(): void
    {
        $this->assertFalse((bool) config('digiflazz.allow_production'));
        $this->assertFalse((bool) config('digiflazz.allow_production_transactions'));
        $this->assertFalse((bool) config('vipayment.enabled'));
        $this->assertSame([], VipService::fulfillableProviders());
        $this->assertSame('development', config('digiflazz.mode'));
    }
}
