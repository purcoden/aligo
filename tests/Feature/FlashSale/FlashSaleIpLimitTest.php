<?php

namespace Tests\Feature\FlashSale;

use App\Models\FlashSale;
use App\Models\FlashSaleIpClaim;
use App\Models\FlashSaleItem;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\FlashSale\FlashSalePricing;
use App\Support\FlashSaleIp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * "1 IP = 1 pembelian Flash Sale" per periode Flash Sale: ditegakkan server-side,
 * atomik di claim Flash Sale (OrderService::draft -> FlashSalePricing::claimFor).
 * Hanya memengaruhi PROMO — checkout normal tidak pernah ditolak karena IP.
 */
class FlashSaleIpLimitTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const NORMAL = 11000;
    private const PROMO  = 8000;
    private const IP_A   = '203.0.113.10';
    private const IP_B   = '203.0.113.11';

    private bool $tripayFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        // Dalam tes REMOTE_ADDR sengaja alamat publik dokumentasi (bukan rentang proxy).
        config(['flash_sale.ip_limit.enabled' => true, 'flash_sale.ip_limit.allow_private' => false]);

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('input_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_blocked_from_sale')->default(false);
            $table->timestamps();
        });
        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
        Schema::create('catalog_filters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('label', 120);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
        \App\Models\CatalogFilter::forgetFallbackLabelCache();

        Cache::flush();
        DB::table('service_categories')->insert(['id' => 1, 'name' => 'Mobile Legends', 'slug' => 'ml', 'input_type' => 'game_id', 'is_active' => 1, 'is_blocked_from_sale' => 0]);
        DB::table('vip_services')->whereIn('id', [1, 2, 3])->delete();
        foreach ([1 => '5 Diamonds', 2 => '12 Diamonds', 3 => '86 Diamonds'] as $id => $name) {
            DB::table('vip_services')->insert([
                'id' => $id, 'kind' => 'game', 'service_category_id' => 1, 'code' => 'ML' . $id, 'name' => $name,
                'sell_price' => self::NORMAL, 'price_basic' => 10000, 'status' => 'available', 'is_active' => 1,
            ]);
        }

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'transaction/create')) {
                if ($this->tripayFails) {
                    return Http::response(['success' => false, 'message' => 'Payment channel is not activated.'], 200);
                }

                return Http::response(['success' => true, 'data' => [
                    'reference' => 'T-IP-1', 'qr_url' => 'https://tripay.test/qr.png', 'expired_time' => time() + 3600,
                    'checkout_url' => 'https://tripay.test/pay/T-IP-1',
                ]], 200);
            }

            if (str_contains($url, 'merchant/payment-channel')) {
                return Http::response(['success' => true, 'data' => [['code' => 'QRIS', 'active' => true]]], 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });
    }

    private function sale(array $attrs = []): FlashSale
    {
        return FlashSale::create(array_merge([
            'title' => 'Flash', 'is_active' => true, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
        ], $attrs));
    }

    private function item(FlashSale $sale, int $serviceId, array $attrs = []): FlashSaleItem
    {
        return FlashSaleItem::create(array_merge([
            'flash_sale_id' => $sale->id, 'vip_service_id' => $serviceId, 'promo_price' => self::PROMO,
            'compare_at_price' => self::NORMAL + 1000, 'quota' => 50, 'sold_offset' => 0, 'sort_order' => 1, 'is_active' => true,
        ], $attrs));
    }

    private function body(array $override = []): array
    {
        static $n = 0;
        $n++;

        return array_merge([
            'service_id' => 1, 'target' => '1234567' . $n, 'name' => 'Budi Contoh',
            'email' => "ip{$n}@example.test", 'phone' => '08123400' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'payment_group' => 'qris', 'payment_channel' => 'qris',
        ], $override);
    }

    /** POST /checkout dari IP tertentu (REMOTE_ADDR). */
    private function checkout(string $ip, array $body = [], array $server = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip] + $server)->postJson('/checkout', $this->body($body));
    }

    private function last(): VipTransaction
    {
        return VipTransaction::orderByDesc('id')->firstOrFail();
    }

    // ------------------------------------------------------------------

    public function test_second_flash_purchase_from_the_same_ip_gets_no_promo_whatever_the_nominal(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->item($sale, 2);

        $this->checkout(self::IP_A, ['service_id' => 1])->assertStatus(201);
        $first = $this->last();
        $this->assertSame(self::PROMO, $first->sell_price);
        $this->assertSame(1, FlashSaleIpClaim::count());

        // Nominal Flash Sale lain, produk lain, dan checkout ulang: semuanya harga normal.
        foreach ([1, 2, 3] as $serviceId) {
            $this->checkout(self::IP_A, ['service_id' => $serviceId])->assertStatus(201);
            $t = $this->last();
            $this->assertSame(self::NORMAL, $t->sell_price, "service {$serviceId}");
            $this->assertNull($t->flash_sale_item_id);
        }

        $this->assertSame(1, VipTransaction::whereNotNull('flash_sale_item_id')->count());
        $this->assertSame(1, FlashSaleIpClaim::count());
    }

    public function test_a_buyer_who_saw_the_promo_is_refused_with_a_clear_safe_message(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->item($sale, 2);

        $this->checkout(self::IP_A, ['service_id' => 1])->assertStatus(201);
        $before = VipTransaction::count();

        $response = $this->checkout(self::IP_A, ['service_id' => 2, 'expected_price' => self::PROMO]);

        $response->assertStatus(422);
        $message = (string) $response->json('message');
        $this->assertStringContainsString('Jatah Flash Sale', $message);
        $this->assertStringContainsString('arga normal', $message);
        foreach (['203.0.113', self::IP_A, 'ALG', 'claim', 'SQL', 'Exception'] as $leak) {
            $this->assertStringNotContainsString($leak, $message);
        }
        $this->assertSame($before, VipTransaction::count(), 'tidak ada pesanan yang dibuat');
    }

    public function test_a_different_ip_still_gets_the_promo(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);

        $this->checkout(self::IP_A)->assertStatus(201);
        $this->checkout(self::IP_B)->assertStatus(201);

        $this->assertSame(2, VipTransaction::whereNotNull('flash_sale_item_id')->count());
        $this->assertSame(2, FlashSaleIpClaim::count());
    }

    public function test_normal_orders_are_never_blocked_or_repriced_by_ip(): void
    {
        // Tanpa Flash Sale sama sekali: IP berapa pun, berapa kali pun.
        foreach (range(1, 4) as $i) {
            $this->checkout(self::IP_A)->assertStatus(201);
            $this->assertSame(self::NORMAL, $this->last()->sell_price);
        }
        $this->assertSame(0, FlashSaleIpClaim::count());

        // Produk di luar Flash Sale dari IP yang sudah memakai jatah: tetap normal & berhasil.
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->checkout(self::IP_A, ['service_id' => 1])->assertStatus(201);
        $this->checkout(self::IP_A, ['service_id' => 3, 'expected_price' => self::NORMAL])->assertStatus(201);
        $this->assertSame(self::NORMAL, $this->last()->sell_price);
    }

    public function test_the_ip_quota_is_per_flash_sale_period(): void
    {
        $periodOne = $this->sale();
        $this->item($periodOne, 1);
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::PROMO, $this->last()->sell_price);

        // Periode pertama berakhir.
        $periodOne->update(['ends_at' => now()->subMinute()]);
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::NORMAL, $this->last()->sell_price, 'tidak ada promo yang berjalan');

        // Periode BARU: jatah baru untuk IP yang sama.
        $periodTwo = $this->sale(['title' => 'Flash 2']);
        $this->item($periodTwo, 1);
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::PROMO, $this->last()->sell_price);
        $this->assertSame(2, FlashSaleIpClaim::count());

        // ...tetapi hanya satu kali di periode itu.
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::NORMAL, $this->last()->sell_price);
    }

    public function test_an_order_that_died_releases_the_ip_allowance_and_the_row_is_reused(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);

        $this->checkout(self::IP_A)->assertStatus(201);
        $first = $this->last();
        $this->assertSame(self::PROMO, $first->sell_price);

        // Masih hidup: jatah terpakai.
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::NORMAL, $this->last()->sell_price);

        // Pesanan pertama benar-benar selesai tanpa bayar (di luar masa tahan): jatah dilepas.
        $first->forceFill(['payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subDay()])->save();
        DB::table('vip_transactions')->where('id', $first->id)->update(['updated_at' => now()->subDay()]);

        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::PROMO, $this->last()->sell_price);
        $this->assertSame(1, FlashSaleIpClaim::count(), 'baris lama dipakai ulang, bukan duplikat');
        $this->assertSame($this->last()->id, (int) FlashSaleIpClaim::first()->vip_transaction_id);

        // Lunas = jatah tetap terpakai selamanya (di periode itu).
        $this->last()->forceFill(['payment_status' => VipTransaction::PAY_PAID])->save();
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::NORMAL, $this->last()->sell_price);
    }

    public function test_a_failed_checkout_deletes_the_order_and_frees_the_allowance(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->tripayFails = true;

        $this->checkout(self::IP_A)->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());
        $this// Produksi: FK nullOnDelete mengosongkan vip_transaction_id; skema tes tanpa FK, jadi yang dinilai hasilnya.
        ->assertFalse(FlashSaleIpClaim::first()->holdsQuota(), 'pesanan terhapus tidak menahan jatah');

        $this->tripayFails = false;
        $this->checkout(self::IP_A)->assertStatus(201);
        $this->assertSame(self::PROMO, $this->last()->sell_price, 'gagal bayar tidak menghabiskan jatah');
    }

    public function test_idempotent_replay_never_uses_the_allowance_twice(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->item($sale, 2);
        $key  = 'k1k2k3k4k5k6k7k8k9k0a1a2a3a4a5a6';
        $body = $this->body(['idempotency_key' => $key, 'service_id' => 1]);

        $first  = $this->withServerVariables(['REMOTE_ADDR' => self::IP_A])->postJson('/checkout', $body)->assertStatus(201);
        $second = $this->withServerVariables(['REMOTE_ADDR' => self::IP_A])->postJson('/checkout', $body)->assertSuccessful();

        $this->assertSame($first->json('data.reference'), $second->json('data.reference'));
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, FlashSaleIpClaim::count());
        $this->assertSame(self::PROMO, VipTransaction::first()->sell_price);
    }

    public function test_the_limit_is_not_enforced_for_proxy_addresses_so_nobody_is_falsely_blocked(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        Log::spy();

        foreach (['127.0.0.1', '10.1.2.3', '172.70.1.5' /* Cloudflare */] as $edge) {
            $this->checkout($edge)->assertStatus(201);
            $this->assertSame(self::PROMO, $this->last()->sell_price, $edge);
        }

        $this->assertSame(0, FlashSaleIpClaim::count());
        Log::shouldHaveReceived('warning')->withArgs(fn($m) => str_contains((string) $m, 'TRUSTED_PROXIES'))->once();
    }

    public function test_the_limit_can_be_switched_off(): void
    {
        config(['flash_sale.ip_limit.enabled' => false]);
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->item($sale, 2);

        $this->checkout(self::IP_A, ['service_id' => 1])->assertStatus(201);
        $this->checkout(self::IP_A, ['service_id' => 2])->assertStatus(201);

        $this->assertSame(2, VipTransaction::whereNotNull('flash_sale_item_id')->count());
    }

    public function test_a_forged_forwarded_for_header_from_an_untrusted_client_cannot_mint_new_allowances(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->item($sale, 2);

        // Klien publik langsung (bukan Cloudflare/proxy tepercaya) mengirim XFF palsu berbeda-beda.
        $this->checkout(self::IP_A, ['service_id' => 1], ['HTTP_X_FORWARDED_FOR' => '198.51.100.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.1'])->assertStatus(201);
        $this->checkout(self::IP_A, ['service_id' => 2], ['HTTP_X_FORWARDED_FOR' => '198.51.100.2', 'HTTP_CF_CONNECTING_IP' => '198.51.100.2'])->assertStatus(201);

        $this->assertSame(self::NORMAL, $this->last()->sell_price, 'header palsu tidak memberi jatah baru');
        $this->assertSame(1, FlashSaleIpClaim::count());
    }

    public function test_the_real_client_ip_behind_cloudflare_is_used_only_when_the_proxy_is_trusted(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->item($sale, 2);

        // REMOTE_ADDR = edge Cloudflare (dipercaya lewat bootstrap/app.php bila TRUSTED_PROXIES=cloudflare):
        // di tes ini default-nya hanya privat, jadi header Cloudflare tidak dipercaya -> IP edge ->
        // batas tidak berlaku (tidak ada false block) alih-alih membagi satu jatah untuk semua orang.
        $this->checkout('172.70.1.5', ['service_id' => 1], ['HTTP_X_FORWARDED_FOR' => self::IP_A])->assertStatus(201);
        $this->checkout('172.70.1.5', ['service_id' => 2], ['HTTP_X_FORWARDED_FOR' => self::IP_B])->assertStatus(201);

        $this->assertSame(0, FlashSaleIpClaim::count());
        $this->assertSame(2, VipTransaction::whereNotNull('flash_sale_item_id')->count());
    }

    // ------------------------------------------------------------------
    // Tampilan = harga yang ditagih
    // ------------------------------------------------------------------

    public function test_display_helpers_hide_the_promo_from_an_ip_that_already_used_it(): void
    {
        $sale = $this->sale();
        $this->item($sale, 1);
        $pricing = app(FlashSalePricing::class);
        $services = collect([VipService::findOrFail(1)]);
        $hashA = FlashSaleIp::hashFor(self::IP_A);
        $hashB = FlashSaleIp::hashFor(self::IP_B);

        $this->assertCount(1, $pricing->itemsFor($services, $hashA));
        $this->assertFalse($pricing->isBlockedByIp($services, $hashA));

        $this->checkout(self::IP_A)->assertStatus(201);

        $this->assertTrue($pricing->itemsFor($services, $hashA)->isEmpty());
        $this->assertTrue($pricing->homepageItems(false, $hashA)->isEmpty(), 'marquee/katalog tidak menawarkan promo yang tak bisa dipakai');
        $this->assertTrue($pricing->isBlockedByIp($services, $hashA));

        // IP lain tidak terpengaruh; tanpa IP (null) = tampilan umum.
        $this->assertCount(1, $pricing->itemsFor($services, $hashB));
        $this->assertCount(1, $pricing->itemsFor($services));
        $this->assertFalse($pricing->isBlockedByIp($services, $hashB));
    }

    public function test_search_and_product_payload_follow_the_same_rule(): void
    {
        DB::table('service_categories')->where('id', 1)->update(['slug' => 'ml']);
        $sale = $this->sale();
        $this->item($sale, 1);
        $this->checkout(self::IP_A)->assertStatus(201);

        $m = new \ReflectionMethod(\App\Http\Controllers\Store\StorefrontController::class, 'nominalGroups');
        $m->setAccessible(true);
        $category = \App\Models\ServiceCategory::findOrFail(1);
        $services = $category->services()->listable()->orderBy('sell_price')->get();
        $pricing = app(FlashSalePricing::class);

        $forA = $m->invoke(app(\App\Http\Controllers\Store\StorefrontController::class), $category, $services, $pricing->itemsFor($services, FlashSaleIp::hashFor(self::IP_A)));
        $forB = $m->invoke(app(\App\Http\Controllers\Store\StorefrontController::class), $category, $services, $pricing->itemsFor($services, FlashSaleIp::hashFor(self::IP_B)));

        $this->assertArrayNotHasKey('flash', $forA[0], 'IP yang sudah memakai jatah: tanpa grup Flash Sale');
        $this->assertTrue($forB[0]['flash']);
        $this->assertSame(self::PROMO, $forB[0]['items'][0]['price']);

        $this->assertNotNull($this->withServerVariables(['REMOTE_ADDR' => self::IP_B])->getJson('/katalog/cari')->json('0.flash'));
        $this->assertNull($this->withServerVariables(['REMOTE_ADDR' => self::IP_A])->getJson('/katalog/cari')->json('0.flash'));
    }

    // ------------------------------------------------------------------
    // Identitas IP
    // ------------------------------------------------------------------

    public function test_ip_hash_is_stable_keyed_and_normalised(): void
    {
        $this->assertSame(FlashSaleIp::hashFor('203.0.113.9'), FlashSaleIp::hashFor('203.0.113.9'));
        $this->assertNotSame(FlashSaleIp::hashFor('203.0.113.9'), FlashSaleIp::hashFor('203.0.113.8'));
        $this->assertStringNotContainsString('203.0.113.9', (string) FlashSaleIp::hashFor('203.0.113.9'));
        $this->assertSame(64, strlen((string) FlashSaleIp::hashFor('203.0.113.9')));

        // IPv6: satu /64 = satu pelanggan; IPv4-mapped = IPv4.
        $this->assertSame(FlashSaleIp::hashFor('2001:db8:1:2::1'), FlashSaleIp::hashFor('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertNotSame(FlashSaleIp::hashFor('2001:db8:1:2::1'), FlashSaleIp::hashFor('2001:db8:1:3::1'));
        $this->assertSame(FlashSaleIp::hashFor('203.0.113.9'), FlashSaleIp::hashFor('::ffff:203.0.113.9'));

        // Tidak valid / proxy / dimatikan -> tidak ada identitas.
        $this->assertNull(FlashSaleIp::hashFor(null));
        $this->assertNull(FlashSaleIp::hashFor('bukan-ip'));
        $this->assertNull(FlashSaleIp::hashFor('127.0.0.1'));
        $this->assertNull(FlashSaleIp::hashFor('2606:4700::1111'));
        config(['flash_sale.ip_limit.enabled' => false]);
        $this->assertNull(FlashSaleIp::hashFor('203.0.113.9'));
    }
}
