<?php

namespace Tests\Feature\FlashSale;

use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\FlashSale\FlashSalePricing;
use App\Services\Vipayment\OrderService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Harga & kuota Flash Sale lewat jalur checkout sungguhan (POST /checkout):
 * harga promo HARUS menjadi sell_price transaksi -> jumlah yang dikirim ke
 * Tripay -> payment_amount, kuota tidak pernah jebol, dan pesanan mati
 * melepaskan kuota.
 */
class FlashSaleCheckoutTest extends TestCase
{
    use BuildsPaymentFixtures;

    private const NORMAL = 11000;
    private const PROMO  = 8000;

    private bool $tripayFails = false;
    private int $lastAmount = 0;

    /** @var array<string, mixed> Jawaban transaction/detail Tripay (verifikasi callback lunas). */
    private array $tripayDetail = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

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

        Cache::flush();
        DB::table('service_categories')->insert(['id' => 1, 'name' => 'Mobile Legends', 'slug' => 'ml', 'input_type' => 'game_id', 'is_active' => 1, 'is_blocked_from_sale' => 0]);
        DB::table('vip_services')->updateOrInsert(['id' => 1], [
            'kind' => 'game', 'service_category_id' => 1, 'code' => 'ML5-S1', 'name' => '5 Diamonds',
            'sell_price' => self::NORMAL, 'price_basic' => 10000, 'status' => 'available', 'is_active' => 1,
        ]);

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'transaction/create')) {
                if ($this->tripayFails) {
                    return Http::response(['success' => false, 'message' => 'Payment channel is not activated.'], 200);
                }

                $this->lastAmount = (int) $request['amount'];

                return Http::response(['success' => true, 'data' => [
                    'reference' => 'T-FLASH-1', 'qr_url' => 'https://tripay.test/qr.png', 'expired_time' => time() + 3600,
                    'checkout_url' => 'https://tripay.test/pay/T-FLASH-1',
                ]], 200);
            }

            if (str_contains($url, 'merchant/payment-channel')) {
                return Http::response(['success' => true, 'data' => [['code' => 'QRIS', 'active' => true]]], 200);
            }

            if (str_contains($url, 'transaction/detail')) {
                return Http::response(['success' => true, 'data' => $this->tripayDetail], 200);
            }

            // VIP Reseller: order diterima, status sukses.
            if (($request['type'] ?? null) === 'order') {
                $this->orderCalls++;

                return Http::response(['result' => true, 'data' => ['trxid' => 'TRX' . $this->orderCalls, 'status' => 'waiting', 'price' => 1]], 200);
            }

            if (($request['type'] ?? null) === 'status') {
                return Http::response(['result' => true, 'data' => [['trxid' => $request['trxid'], 'status' => 'success', 'note' => 'ok']]], 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });
    }

    private function flash(array $sale = [], array $item = [], int $serviceId = 1): FlashSaleItem
    {
        $flashSale = FlashSale::create(array_merge([
            'title' => 'Flash', 'is_active' => true,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
        ], $sale));

        return FlashSaleItem::create(array_merge([
            'flash_sale_id' => $flashSale->id, 'vip_service_id' => $serviceId,
            'promo_price' => self::PROMO, 'compare_at_price' => self::NORMAL + 1000,
            'quota' => 5, 'sold_offset' => 0, 'sort_order' => 1, 'is_active' => true,
        ], $item));
    }

    private function body(array $override = []): array
    {
        static $n = 0;
        $n++;

        return array_merge([
            'service_id'      => 1,
            'target'          => '1234567' . $n,
            'name'            => 'Budi Contoh',
            'email'           => "budi{$n}@example.test",
            'phone'           => '08123456' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'payment_group'   => 'qris',
            'payment_channel' => 'qris',
        ], $override);
    }

    // ------------------------------------------------------------------
    // Harga: tampil = ditagih = payment
    // ------------------------------------------------------------------

    public function test_promo_price_is_what_checkout_charges_and_what_tripay_receives(): void
    {
        $item = $this->flash();

        $response = $this->postJson('/checkout', $this->body());

        $response->assertStatus(201)->assertJsonPath('data.amount', self::PROMO);

        $t = VipTransaction::firstOrFail();

        $this->assertSame(self::PROMO, $t->sell_price);
        $this->assertSame($item->id, $t->flash_sale_item_id);
        $this->assertSame(10000, $t->cost_price, 'modal tidak berubah');
        $this->assertSame($t->payment_amount, $this->lastAmount, 'jumlah ke Tripay = payment_amount');
        $this->assertSame($t->payment_amount, self::PROMO + $t->payment_fee, 'total = harga promo + fee, tidak ada angka normal yang bocor');
        $this->assertSame(self::NORMAL, data_get($t->meta, 'flash_sale.normal_price'));
    }

    public function test_client_cannot_inject_price_or_item(): void
    {
        $this->flash();

        $this->postJson('/checkout', $this->body(['sell_price' => 1, 'cost_price' => 1, 'flash_sale_item_id' => 999, 'payment_amount' => 1]))
            ->assertStatus(201);

        $t = VipTransaction::firstOrFail();
        $this->assertSame(self::PROMO, $t->sell_price);
        $this->assertNotSame(999, $t->flash_sale_item_id);
        $this->assertSame(10000, $t->cost_price);
    }

    public function test_expected_price_is_only_a_guard_and_a_mismatch_creates_nothing(): void
    {
        $this->flash();

        $this->postJson('/checkout', $this->body(['expected_price' => self::NORMAL]))->assertStatus(422);
        $this->assertSame(0, VipTransaction::count(), 'tidak ada transaksi / kuota terpakai');

        $this->postJson('/checkout', $this->body(['expected_price' => self::PROMO]))->assertStatus(201);
        $this->assertSame(self::PROMO, VipTransaction::firstOrFail()->sell_price);
    }

    public function test_expected_price_of_an_ended_promo_is_rejected_instead_of_silently_charging_more(): void
    {
        $this->flash(['ends_at' => now()->subMinute(), 'starts_at' => now()->subHour()]);

        $this->postJson('/checkout', $this->body(['expected_price' => self::PROMO]))->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());
    }

    public function test_promo_is_not_applied_when_it_is_not_valid(): void
    {
        $cases = [
            'sale inactive' => [['is_active' => false], []],
            'item inactive' => [[], ['is_active' => false]],
            'not started'   => [['starts_at' => now()->addHour(), 'ends_at' => now()->addDay()], []],
            'expired'       => [['starts_at' => now()->subDay(), 'ends_at' => now()->subMinute()], []],
            'quota used up' => [[], ['quota' => 3, 'sold_offset' => 3]],
            'dearer'        => [[], ['promo_price' => self::NORMAL + 500, 'compare_at_price' => self::NORMAL + 900]],
        ];

        foreach ($cases as $label => [$sale, $item]) {
            DB::table('vip_transactions')->delete();
            DB::table('flash_sale_items')->delete();
            DB::table('flash_sales')->delete();

            $this->flash($sale, $item);

            $this->postJson('/checkout', $this->body())->assertStatus(201);

            $t = VipTransaction::firstOrFail();
            $this->assertSame(self::NORMAL, $t->sell_price, $label);
            $this->assertNull($t->flash_sale_item_id, $label);
        }
    }

    public function test_promo_stops_when_the_regular_price_drops_to_or_below_it(): void
    {
        // Sinkronisasi/margin menurunkan harga jual di bawah promo: promo tidak
        // boleh menaikkan harga pelanggan.
        $this->flash();
        DB::table('vip_services')->where('id', 1)->update(['sell_price' => 7500]);

        $this->postJson('/checkout', $this->body())->assertStatus(201);

        $t = VipTransaction::firstOrFail();
        $this->assertSame(7500, $t->sell_price);
        $this->assertNull($t->flash_sale_item_id);
    }

    public function test_service_resave_and_price_recalculation_never_touch_the_promo(): void
    {
        $item = $this->flash();

        $service = VipService::findOrFail(1);
        $service->margin_type  = 'percent';
        $service->margin_value = 20;
        $service->save(); // hook saving menghitung ulang sell_price dari modal + margin

        $this->assertSame(self::PROMO, $item->fresh()->promo_price);
        $this->assertSame(self::PROMO, $item->fresh()->promo_price);
        $this->assertSame(12000, $service->fresh()->sell_price, 'harga normal tetap dari rumus margin');

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::PROMO, VipTransaction::firstOrFail()->sell_price);
    }

    public function test_social_and_joki_services_never_get_flash_price(): void
    {
        $this->flash([], [], 1);
        DB::table('vip_services')->where('id', 1)->update(['kind' => 'social']);

        $svc = VipService::findOrFail(1);
        $this->assertNull(app(FlashSalePricing::class)->claim($svc, 1));

        DB::table('vip_services')->where('id', 1)->update(['kind' => 'game', 'meta' => json_encode(['joki' => true])]);
        $this->assertNull(app(FlashSalePricing::class)->claim(VipService::findOrFail(1), 1));
    }

    public function test_quantity_above_one_never_gets_flash_price(): void
    {
        $this->flash();

        $this->assertNull(app(FlashSalePricing::class)->claim(VipService::findOrFail(1), 2));
    }

    // ------------------------------------------------------------------
    // Kuota
    // ------------------------------------------------------------------

    public function test_quota_is_per_order_and_never_exceeded(): void
    {
        $item = $this->flash([], ['quota' => 2, 'sold_offset' => 1]); // tersisa 1

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->postJson('/checkout', $this->body())->assertStatus(201);

        $prices = VipTransaction::orderBy('id')->pluck('sell_price')->all();
        $this->assertSame([self::PROMO, self::NORMAL, self::NORMAL], $prices);
        $this->assertSame(1, VipTransaction::where('flash_sale_item_id', $item->id)->count());
        $this->assertSame(2, $item->fresh()->soldCount(), 'sold_offset 1 + 1 pesanan hidup');
    }

    public function test_draft_claims_the_last_unit_only_once_even_when_both_calls_see_it_available(): void
    {
        $item = $this->flash([], ['quota' => 1]);
        $service = VipService::findOrFail(1);

        // Dua draft berurutan dari objek layanan yang sama (keduanya "melihat"
        // kuota sisa 1 saat dimuat): yang kedua harus membaca ulang di dalam
        // transaksi, bukan memakai hitungan basi.
        $orders = app(OrderService::class);
        $input  = ['target' => '12345678'];

        $a = $orders->draft($service, $input, ['channel' => 'web', 'status' => 'unpaid', 'payment_status' => 'unpaid'], true);
        $b = $orders->draft($service, $input, ['channel' => 'web', 'status' => 'unpaid', 'payment_status' => 'unpaid'], true);

        $this->assertSame(self::PROMO, $a->sell_price);
        $this->assertSame(self::NORMAL, $b->sell_price);
        $this->assertSame(1, $item->fresh()->liveOrderCount());
    }

    public function test_dead_orders_release_the_quota_without_any_release_hook(): void
    {
        $item = $this->flash([], ['quota' => 1]);

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $first = VipTransaction::firstOrFail();

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::NORMAL, VipTransaction::orderByDesc('id')->first()->sell_price, 'kuota penuh selama pesanan pertama hidup');

        foreach ([
            ['payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED],
            ['payment_status' => VipTransaction::PAY_FAILED,  'status' => VipTransaction::STATUS_CANCELED],
            ['payment_status' => VipTransaction::PAY_REFUND,  'status' => VipTransaction::STATUS_ERROR],
            ['payment_status' => VipTransaction::PAY_UNPAID,  'status' => VipTransaction::STATUS_CANCELED],
        ] as $dead) {
            $this->finish($first, $dead);
            $this->assertSame(0, $item->liveOrderCount(), json_encode($dead));
        }

        // Dihapus (jalur gagal-bayar CheckoutController) juga melepaskan.
        $first->forceFill(['payment_status' => VipTransaction::PAY_UNPAID, 'status' => VipTransaction::STATUS_UNPAID])->save();
        $this->assertSame(1, $item->liveOrderCount());
        $first->delete();
        $this->assertSame(0, $item->fresh()->liveOrderCount());
    }

    public function test_paid_and_in_flight_orders_keep_holding_the_quota(): void
    {
        $item = $this->flash([], ['quota' => 5]);

        foreach ([
            [VipTransaction::PAY_UNPAID, VipTransaction::STATUS_UNPAID],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_PENDING],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_WAITING],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_PROCESSING],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_SUCCESS],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_ERROR], // lunas tapi provider gagal: masih utang ke pelanggan
        ] as $i => [$pay, $status]) {
            $this->paidTransaction([
                'reference' => 'ALGHOLD' . $i, 'flash_sale_item_id' => $item->id,
                'payment_status' => $pay, 'status' => $status,
            ]);
        }

        $this->assertSame(6, $item->liveOrderCount());
    }

    /** @param array<string, mixed> $overrides */
    private function heldOrder(FlashSaleItem $item, string $ref, array $overrides): VipTransaction
    {
        $ago = $overrides['updated_ago'] ?? null;
        unset($overrides['updated_ago']);

        $group = $overrides['payment_group'] ?? null;
        $overrides += ['payment_gateway' => in_array($group, ['manual_transfer', 'qris_manual'], true) ? $group : 'tripay'];

        $t = $this->paidTransaction($overrides + ['reference' => 'ALGQ' . $ref, 'flash_sale_item_id' => $item->id, 'trx_id' => null]);

        if ($ago !== null) {
            DB::table('vip_transactions')->where('id', $t->id)->update(['updated_at' => now()->subMinutes($ago)]);
        }

        return $t->refresh();
    }

    /** Menua-kan status mati (expired/failed) ke luar masa tahan: benar-benar selesai. */
    private function finish(VipTransaction $t, array $attrs): void
    {
        $t->forceFill($attrs)->save();
        DB::table('vip_transactions')->where('id', $t->id)->update([
            'updated_at' => now()->subDays(1), 'payment_expired_at' => now()->subDays(1),
        ]);
    }

    public function test_expired_manual_order_keeps_holding_quota_during_the_proof_grace_period(): void
    {
        $item  = $this->flash([], ['quota' => 1]);
        $grace = (int) config('payment.manual_late_proof_grace_minutes', 120);
        $this->assertSame(120, $grace);

        $manual = $this->heldOrder($item, 'M1', [
            'payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_EXPIRED,
            'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subMinutes(10),
        ]);

        $this->assertSame(1, $item->liveOrderCount(), 'baru expired 10 menit: masih bisa dihidupkan bukti terlambat');

        // Sehingga checkout berikutnya tidak mengambil unit yang masih "dipegang".
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::NORMAL, VipTransaction::orderByDesc('id')->first()->sell_price);

        // Batas masa tenggang: tepat sebelum lewat masih menahan, sesudahnya dilepas.
        $manual->forceFill(['payment_expired_at' => now()->subMinutes($grace - 1)])->save();
        $this->assertSame(1, $item->liveOrderCount());

        $manual->forceFill(['payment_expired_at' => now()->subMinutes($grace + 1)])->save();
        $this->assertSame(0, $item->liveOrderCount(), 'masa tenggang lewat: kuota dilepas');

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::PROMO, VipTransaction::orderByDesc('id')->first()->sell_price, 'unit yang dilepas bisa dipakai lagi');
    }

    public function test_grace_period_applies_to_manual_groups_only_and_not_to_finished_orders(): void
    {
        $item = $this->flash([], ['quota' => 10]);
        $soon = now()->subMinutes(10);
        $dead = ['payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => $soon];

        $this->heldOrder($item, 'G1', $dead + ['payment_group' => 'qris_manual']);
        $this->assertSame(1, $item->liveOrderCount(), 'QRIS manual juga punya masa tenggang');

        // Tripay punya masa tahan SENDIRI (flash_late_paid_grace_minutes), bukan masa tenggang bukti.
        $this->heldOrder($item, 'G2', $dead + ['payment_group' => 'qris']);
        $this->assertSame(2, $item->liveOrderCount(), 'Tripay expired 10 menit lalu: masih ditahan (lunas terlambat mungkin tiba)');
        DB::table('vip_transactions')->where('reference', 'ALGQG2')->update(['payment_expired_at' => now()->subMinutes(130)]);
        $this->assertSame(1, $item->liveOrderCount(), 'Tripay expired lewat masa tahan: dilepas');

        $this->heldOrder($item, 'G3', $dead + ['payment_group' => 'manual_transfer', 'trx_id' => 'TRX9']);
        $this->assertSame(1, $item->liveOrderCount(), 'sudah diteruskan ke provider: bukan kandidat bukti terlambat');

        $this->heldOrder($item, 'G4', ['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_FAILED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => $soon]);
        $this->assertSame(1, $item->liveOrderCount(), 'ditolak admin (failed) selesai: tidak ditahan');

        $this->heldOrder($item, 'G5', array_merge($dead, ['payment_group' => 'manual_transfer', 'payment_expired_at' => null]));
        $this->assertSame(1, $item->liveOrderCount(), 'tanpa batas waktu: tidak ada masa tenggang');
    }

    public function test_paid_orders_always_hold_quota_even_while_canceled(): void
    {
        $item = $this->flash([], ['quota' => 10]);

        // Callback PAID tiba setelah EXPIRED/FAILED, sebelum fulfill membukanya lagi.
        $this->heldOrder($item, 'P1', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_CANCELED]);
        $this->assertSame(1, $item->liveOrderCount());

        $this->heldOrder($item, 'P2', ['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subDays(3)]);
        $this->assertSame(2, $item->liveOrderCount(), 'lunas menahan tanpa batas waktu');

        // Refund = uang kembali: selesai.
        $this->heldOrder($item, 'P3', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_REFUND, 'status' => VipTransaction::STATUS_CANCELED]);
        $this->assertSame(2, $item->liveOrderCount());
    }

    public function test_finished_expired_and_failed_orders_do_not_hold_quota(): void
    {
        $item = $this->flash([], ['quota' => 10]);
        $old  = now()->subDays(1);

        foreach ([
            ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => $old],
            ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_FAILED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => $old, 'updated_ago' => 1440],
            ['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => $old],
            ['payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_FAILED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => $old, 'updated_ago' => 5],
        ] as $i => $row) {
            $this->heldOrder($item, 'F' . $i, $row);
        }

        $this->assertSame(0, $item->liveOrderCount());
    }

    public function test_tripay_expired_and_failed_orders_hold_quota_during_the_late_paid_grace_only(): void
    {
        $item = $this->flash([], ['quota' => 10]);
        $this->assertSame(120, (int) config('payment.flash_late_paid_grace_minutes'));

        $expired = $this->heldOrder($item, 'T1', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subMinutes(5)]);
        $failed  = $this->heldOrder($item, 'T2', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_FAILED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->addMinutes(30)]);
        $this->assertSame(2, $item->liveOrderCount());

        // Lewat masa tahan: EXPIRED dihitung dari payment_expired_at, FAILED dari waktu status berubah.
        $expired->forceFill(['payment_expired_at' => now()->subMinutes(121)])->saveQuietly();
        DB::table('vip_transactions')->where('id', $failed->id)->update(['updated_at' => now()->subMinutes(121)]);
        $this->assertSame(0, $item->liveOrderCount());

        // Sudah diteruskan ke provider (trx_id) / tanpa payment_expired_at: tidak ikut masa tahan.
        $this->heldOrder($item, 'T3', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subMinutes(5), 'trx_id' => 'TRX7']);
        $this->heldOrder($item, 'T4', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => null, 'updated_ago' => 200]);
        $this->assertSame(0, $item->liveOrderCount(), 'tanpa payment_expired_at: waktu status berubah yang dipakai, sudah lewat');

        $this->heldOrder($item, 'T4b', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => null]);
        $this->assertSame(1, $item->liveOrderCount(), 'tanpa payment_expired_at tetapi baru berubah: masih ditahan');
        DB::table('vip_transactions')->where('reference', 'ALGQT4b')->delete();

        // Dapat dimatikan lewat config (0 = langsung dilepas).
        config(['payment.flash_late_paid_grace_minutes' => 0]);
        $this->heldOrder($item, 'T5', ['payment_group' => 'qris', 'payment_status' => VipTransaction::PAY_EXPIRED, 'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subMinutes(1)]);
        $this->assertSame(0, $item->liveOrderCount());
    }

    // ------------------------------------------------------------------
    // Tripay EXPIRED -> PAID (webhook sungguhan)
    // ------------------------------------------------------------------

    private const PAY_REF = 'ALG-FLASH-PAYREF';
    private const TRIPAY_REF = 'T-FLASH-REF';

    /** @param array<string, mixed> $body */
    private function webhook(array $body)
    {
        $raw = json_encode($body);

        return $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => hash_hmac('sha256', $raw, 'tp-private'),
            'HTTP_X_CALLBACK_EVENT' => 'payment_status',
        ], $raw);
    }

    private function tripayBody(string $status): array
    {
        return ['reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'payment_method_code' => 'QRIS',
            'total_amount' => 8000, 'amount' => 8000, 'status' => $status, 'paid_at' => time()];
    }

    private function flashOrderViaCheckout(): VipTransaction
    {
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $t = VipTransaction::orderByDesc('id')->firstOrFail();
        $t->forceFill([
            'payment_reference' => self::PAY_REF, 'payment_amount' => self::PROMO, 'payment_fee' => 0,
            'meta' => array_merge($t->meta ?? [], ['tripay_reference' => self::TRIPAY_REF]),
        ])->save();

        return $t->refresh();
    }

    public function test_expired_then_paid_callback_never_overshoots_while_inside_the_hold_window(): void
    {
        $this->tripayDetail = ['reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => self::PROMO, 'status' => 'PAID', 'paid_at' => time()];
        $item = $this->flash([], ['quota' => 1]);
        $a = $this->flashOrderViaCheckout();
        $this->assertSame(self::PROMO, $a->sell_price);

        // Tripay melaporkan EXPIRED.
        $this->webhook($this->tripayBody('EXPIRED'))->assertOk();
        $a->refresh();
        $this->assertSame([VipTransaction::PAY_EXPIRED, VipTransaction::STATUS_CANCELED], [$a->payment_status, $a->status]);
        $a->forceFill(['payment_expired_at' => now()->subMinutes(5)])->save();
        $this->assertSame(1, $item->liveOrderCount(), 'unit masih ditahan');

        // Pembeli lain: tidak mendapat unit yang masih ditahan -> harga normal.
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $b = VipTransaction::orderByDesc('id')->first();
        $this->assertSame(self::NORMAL, $b->sell_price);
        $this->assertNull($b->flash_sale_item_id);

        // Lunas TERLAMBAT untuk A: diterima apa adanya, harga tetap promo, kuota tidak terlampaui.
        $this->webhook($this->tripayBody('PAID'))->assertOk();
        $a->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $a->payment_status);
        $this->assertSame(self::PROMO, $a->sell_price, 'tidak ada repricing');
        $this->assertNotNull($a->trx_id, 'fulfillment berjalan normal');
        $this->assertSame(1, $item->fresh()->liveOrderCount());
        $this->assertSame(1, $this->orderCalls, 'tepat satu order ke provider');
        $this->assertNull(data_get($a->meta, 'attention'), 'kuota tidak terlampaui: tidak ada penanda');
    }

    public function test_paid_callback_after_the_hold_window_is_honored_unchanged_and_flagged_when_it_overshoots(): void
    {
        $this->tripayDetail = ['reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => self::PROMO, 'status' => 'PAID', 'paid_at' => time()];
        $item = $this->flash([], ['quota' => 1]);
        $a = $this->flashOrderViaCheckout();

        $this->webhook($this->tripayBody('EXPIRED'))->assertOk();
        // Masa tahan lewat -> unit dilepas -> pembeli lain mengambilnya.
        $a->refresh()->forceFill(['payment_expired_at' => now()->subMinutes(200)])->save();
        $this->assertSame(0, $item->liveOrderCount());
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $b = VipTransaction::orderByDesc('id')->first();
        $this->assertSame(self::PROMO, $b->sell_price);

        // Lunas sangat terlambat untuk A: uang sudah masuk -> TIDAK ditolak, TIDAK di-reprice.
        $this->webhook($this->tripayBody('PAID'))->assertOk();
        $a->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $a->payment_status);
        $this->assertSame(self::PROMO, $a->sell_price);
        $this->assertNotNull($a->trx_id);
        $this->assertSame(2, $item->fresh()->liveOrderCount(), 'kuota terlampaui — jujur terlihat, tidak disembunyikan');

        // ...dan admin diberi tahu, tanpa tindakan otomatis.
        $this->assertSame(\App\Services\Payment\OrderAttention::FLASH_QUOTA_EXCEEDED, data_get($a->meta, 'attention.reason'));
        $this->assertSame(self::PROMO, $a->sell_price);
        $this->assertNull(data_get($b->fresh()->meta, 'attention'), 'order lain tidak tersentuh');
    }

    public function test_normal_expired_then_paid_without_flash_is_unchanged_and_never_flagged(): void
    {
        $this->tripayDetail = ['reference' => self::TRIPAY_REF, 'merchant_ref' => self::PAY_REF, 'amount' => self::NORMAL, 'status' => 'PAID', 'paid_at' => time()];

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $t = VipTransaction::firstOrFail();
        $t->forceFill(['payment_reference' => self::PAY_REF, 'payment_amount' => self::NORMAL, 'payment_fee' => 0,
            'meta' => array_merge($t->meta ?? [], ['tripay_reference' => self::TRIPAY_REF])])->save();

        $body = $this->tripayBody('EXPIRED');
        $body['total_amount'] = $body['amount'] = self::NORMAL;
        $this->webhook($body)->assertOk();
        $body['status'] = 'PAID';
        $this->webhook($body)->assertOk();

        $t->refresh();
        $this->assertSame(VipTransaction::PAY_PAID, $t->payment_status);
        $this->assertSame(self::NORMAL, $t->sell_price);
        $this->assertNull($t->flash_sale_item_id);
        $this->assertNull(data_get($t->meta, 'attention'));
        $this->assertNotNull($t->trx_id);
    }

    public function test_late_proof_revival_after_grace_release_is_not_possible_but_within_grace_it_stays_counted(): void
    {
        $item = $this->flash([], ['quota' => 1]);
        $a = $this->heldOrder($item, 'R1', [
            'payment_group' => 'manual_transfer', 'payment_status' => VipTransaction::PAY_EXPIRED,
            'status' => VipTransaction::STATUS_CANCELED, 'payment_expired_at' => now()->subMinutes(30),
        ]);

        // Bukti terlambat masuk (PaymentService::submitManualTransferProof menulis ini).
        $a->forceFill(['payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION, 'status' => VipTransaction::STATUS_UNPAID])->save();
        $this->assertSame(1, $item->liveOrderCount());

        // Admin approve.
        $a->forceFill(['payment_status' => VipTransaction::PAY_PAID])->save();
        $this->assertSame(1, $item->liveOrderCount());

        // Tidak pernah ada dua pesanan promo untuk kuota 1.
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::NORMAL, VipTransaction::orderByDesc('id')->first()->sell_price);
    }

    public function test_gateway_failure_leaves_no_order_and_does_not_consume_quota(): void
    {
        $item = $this->flash([], ['quota' => 1]);
        $this->tripayFails = true;

        $this->postJson('/checkout', $this->body())->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());
        $this->assertSame(0, $item->liveOrderCount());

        $this->tripayFails = false;
        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::PROMO, VipTransaction::firstOrFail()->sell_price);
    }

    public function test_idempotent_replay_returns_the_same_order_and_uses_no_second_quota(): void
    {
        $item = $this->flash([], ['quota' => 5]);
        $key  = 'a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6';
        $body = $this->body(['idempotency_key' => $key]);

        $first  = $this->postJson('/checkout', $body)->assertStatus(201);
        $second = $this->postJson('/checkout', $body)->assertSuccessful();

        $this->assertSame($first->json('data.reference'), $second->json('data.reference'));
        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(1, $item->liveOrderCount());
    }

    // ------------------------------------------------------------------
    // Jalur non-storefront tidak berubah
    // ------------------------------------------------------------------

    public function test_admin_style_draft_without_the_flag_ignores_flash_sale(): void
    {
        $item = $this->flash();

        $t = app(OrderService::class)->draft(VipService::findOrFail(1), ['target' => '12345678']);

        $this->assertSame(self::NORMAL, $t->sell_price);
        $this->assertNull($t->flash_sale_item_id);
        $this->assertSame(0, $item->liveOrderCount());
    }

    public function test_price_mismatch_message_is_safe_for_customers(): void
    {
        $this->flash();

        try {
            app(OrderService::class)->draft(VipService::findOrFail(1), ['target' => '12345678', 'expected_price' => 1], [], true);
            $this->fail('harus ditolak');
        } catch (RuntimeException $e) {
            $this->assertSame('Harga produk telah berubah dan pesanan tidak dibuat. Muat ulang halaman lalu coba lagi.', \App\Support\SafeMessage::forCustomer($e, 'fallback'));
        }
    }

    // ------------------------------------------------------------------
    // Tampilan memakai aturan yang sama
    // ------------------------------------------------------------------

    public function test_display_helpers_agree_with_what_checkout_charges(): void
    {
        $item = $this->flash([], ['quota' => 2]);
        $pricing = app(FlashSalePricing::class);

        $shown = $pricing->itemsFor(collect([VipService::findOrFail(1)]));
        $this->assertSame(self::PROMO, $shown->get(1)->promo_price);

        // Habiskan kuota: tampilan dan checkout sama-sama kembali ke harga normal.
        foreach (range(1, 2) as $i) {
            $this->postJson('/checkout', $this->body())->assertStatus(201);
        }
        $this->assertTrue($pricing->itemsFor(collect([VipService::findOrFail(1)]))->isEmpty());
        $this->assertNull($pricing->claim(VipService::findOrFail(1), 1));
    }

    public function test_product_page_payload_shows_the_same_price_checkout_will_charge(): void
    {
        $this->flash([], ['quota' => 10, 'sold_offset' => 4]);
        $service = VipService::findOrFail(1);
        $flash   = app(FlashSalePricing::class)->itemsFor(collect([$service]))->get(1);

        $nominalItem = new \ReflectionMethod(\App\Http\Controllers\Store\StorefrontController::class, 'nominalItem');
        $nominalItem->setAccessible(true);
        $controller = app(\App\Http\Controllers\Store\StorefrontController::class);

        $withFlash = $nominalItem->invoke($controller, $service, false, false, null, false, $flash);
        $without   = $nominalItem->invoke($controller, $service);

        $this->assertSame(self::PROMO, $withFlash['price']);
        $this->assertSame(['originalPrice' => self::NORMAL + 1000, 'remaining' => 6, 'percent' => 33, 'sold' => 4, 'quota' => 10], $withFlash['flash']);
        $this->assertSame(self::NORMAL, $without['price']);
        $this->assertNull($without['flash']);

        $this->postJson('/checkout', $this->body(['expected_price' => $withFlash['price']]))->assertStatus(201);
        $this->assertSame($withFlash['price'], VipTransaction::firstOrFail()->sell_price);
    }

    public function test_marquee_card_renders_prices_progress_and_hides_copies_from_assistive_tech(): void
    {
        $this->flash([], ['quota' => 200, 'sold_offset' => 50]);
        DB::table('service_categories')->where('id', 1)->update(['slug' => 'ml']);
        $item = app(FlashSalePricing::class)->homepageItems()->first();

        $real = view('store.partials.flash-card', ['item' => $item])->render();
        $copy = view('store.partials.flash-card', ['item' => $item, 'duplicate' => true])->render();

        foreach ([$real, $copy] as $html) {
            $this->assertStringContainsString('Rp 8.000', $html);
            $this->assertStringContainsString('Rp 12.000', $html);
            $this->assertStringContainsString('-33%', $html);
            $this->assertStringContainsString('pp-nominal-btn', $html, 'memakai kartu nominal yang sudah ada');
            $this->assertStringContainsString('pp-nominal-btn__orig', $html);
            $this->assertStringNotContainsString('is-soldout', $html);
            $this->assertStringContainsString('50 / 200 terjual', $html);
            $this->assertStringContainsString('width: 25%', $html);
            $this->assertStringContainsString('data-flash-end="' . $item->flashSale->ends_at->getTimestamp() * 1000 . '"', $html);
        }

        // Hanya tag <li>/<a> kartu yang dinilai (ikon SVG di dalamnya memang aria-hidden).
        preg_match('~<li class="flash-card"[^>]*>~s', $real, $realLi);
        preg_match('~<li class="flash-card"[^>]*>~s', $copy, $copyLi);
        $this->assertStringNotContainsString('aria-hidden', $realLi[0]);
        $this->assertStringNotContainsString('inert', $realLi[0]);
        $this->assertStringContainsString('aria-hidden="true"', $copyLi[0]);
        $this->assertStringContainsString('inert', $copyLi[0]);
        $this->assertStringNotContainsString('tabindex', $real);
        $this->assertStringContainsString('tabindex="-1"', $copy);
    }

    public function test_homepage_items_hide_unsellable_and_exhausted_items_and_empty_means_no_section(): void
    {
        $pricing = app(FlashSalePricing::class);
        $this->assertTrue($pricing->homepageItems()->isEmpty());

        $item = $this->flash();
        $this->assertCount(1, $pricing->homepageItems());
        $this->assertSame(0, $pricing->homepageItems()->first()->sold_count);

        DB::table('vip_services')->where('id', 1)->update(['status' => 'empty']);
        $this->assertTrue($pricing->homepageItems()->isEmpty(), 'produk habis tidak ditampilkan');

        DB::table('vip_services')->where('id', 1)->update(['status' => 'available', 'is_active' => 0]);
        $this->assertTrue($pricing->homepageItems()->isEmpty(), 'produk nonaktif tidak ditampilkan');

        DB::table('vip_services')->where('id', 1)->update(['is_active' => 1]);
        DB::table('service_categories')->where('id', 1)->update(['name' => 'Mobile Legends Vilog']);
        $this->assertTrue($pricing->homepageItems()->isEmpty(), 'kategori terblokir tidak ditampilkan');

        DB::table('service_categories')->where('id', 1)->update(['name' => 'Mobile Legends']);
        $item->update(['quota' => 1, 'sold_offset' => 1]);
        $this->assertTrue($pricing->homepageItems()->isEmpty(), 'kuota habis tidak ditampilkan');
    }

    public function test_promo_equal_to_normal_is_charged_as_promo_and_compare_at_is_display_only(): void
    {
        // Contoh bisnis: harga normal == harga promo, harga coret hanya anchor marketing.
        $item = $this->flash([], ['promo_price' => self::NORMAL, 'compare_at_price' => 99999]);

        $this->postJson('/checkout', $this->body())->assertStatus(201)->assertJsonPath('data.amount', self::NORMAL);

        $t = VipTransaction::firstOrFail();
        $this->assertSame(self::NORMAL, $t->sell_price);
        $this->assertSame($item->id, $t->flash_sale_item_id, 'tetap pesanan Flash Sale: kuota terpakai');
        $this->assertSame(1, $item->fresh()->soldCount());
        $this->assertSame(99999, data_get($t->meta, 'flash_sale.original_price'));
        $this->assertSame(self::NORMAL, data_get($t->meta, 'flash_sale.promo_price'));
    }

    public function test_compare_at_price_never_changes_what_is_charged_or_the_normal_price(): void
    {
        $item = $this->flash([], ['compare_at_price' => 500000]);

        $this->postJson('/checkout', $this->body())->assertStatus(201);
        $this->assertSame(self::PROMO, VipTransaction::firstOrFail()->sell_price);

        $item->update(['compare_at_price' => 9000000]);
        $this->assertSame(self::NORMAL, VipService::findOrFail(1)->sell_price, 'harga jual normal = sumber kebenaran produk');
        $this->assertSame(self::PROMO, app(FlashSalePricing::class)->claim(VipService::findOrFail(1), 1)->promo_price);
    }

    public function test_normal_checkout_without_flash_sale_uses_regular_price(): void
    {
        $this->postJson('/checkout', $this->body())->assertStatus(201);

        $t = VipTransaction::firstOrFail();
        $this->assertSame(self::NORMAL, $t->sell_price);
        $this->assertNull($t->flash_sale_item_id);
    }

    public function test_margin_is_computed_from_cost_and_normal_price_only(): void
    {
        DB::table('vip_services')->where('id', 1)->update(['price_basic' => 48000, 'sell_price' => 50600]);
        $this->flash([], ['promo_price' => 50600, 'compare_at_price' => 52000]);

        $service = VipService::findOrFail(1);
        $this->assertSame(2600, $service->profit);
        $this->assertSame(5.14, $service->margin_percent);

        DB::table('flash_sale_items')->update(['compare_at_price' => 70000]);
        $service = VipService::findOrFail(1);
        $this->assertSame(2600, $service->profit, 'harga coret tidak memengaruhi margin');
        $this->assertSame(5.14, $service->margin_percent);
    }
}
