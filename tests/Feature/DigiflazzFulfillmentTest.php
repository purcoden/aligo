<?php

namespace Tests\Feature;

use App\Mail\OrderStatusUpdatedMail;
use App\Models\ProviderWebhookLog;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\ProviderUnavailableException;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\TransactionUpdater;
use App\Services\Vipayment\VipaymentClient;
use App\Services\Vipayment\VipaymentDisabledException;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DigiflazzFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsecret-test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.mode' => 'development',
            'digiflazz.fulfillment_enabled' => true,
            'digiflazz.allow_production_transactions' => false,
            'digiflazz.ca_bundle' => null,
            'digiflazz.retry_sleep_ms' => 0,
            'digiflazz.webhook_secret' => self::SECRET,
            'digiflazz.credentials.development' => ['username' => 'devuser', 'api_key' => 'devkey'],
            'digiflazz.credentials.production' => ['username' => 'produser', 'api_key' => 'prodkey'],
            'vipayment.enabled' => false,
            'cache.stores.file.path' => sys_get_temp_dir() . '/favor-test-cache-' . static::class,
        ]);
        Cache::store('file')->flush();
        Cache::flush();
    }

    private function service(array $over = []): VipService
    {
        $cat = ServiceCategory::firstOrCreate(['kind' => 'game', 'name' => 'GAME A'], ['label' => 'GAME A', 'sort_order' => 1, 'is_active' => true]);

        return VipService::create($over + [
            'kind' => 'game', 'provider' => 'digiflazz', 'service_category_id' => $cat->id, 'code' => 'ML86', 'category' => 'GAME A',
            'name' => '86 Diamonds', 'price_basic' => 18000, 'price_premium' => 18000, 'price_special' => 18000,
            'margin_type' => 'percent', 'margin_value' => 10, 'status' => 'available', 'is_active' => true,
        ]);
    }

    private function trx(VipService $s, array $over = []): VipTransaction
    {
        return VipTransaction::create($over + [
            'reference' => 'FAV-' . strtoupper(substr(md5(uniqid('', true)), 0, 10)),
            'vip_service_id' => $s->id, 'provider' => $s->provider, 'kind' => 'game',
            'service_code' => $s->code, 'service_name' => $s->name, 'target' => '12345678', 'zone' => '1234',
            'quantity' => 1, 'cost_price' => 18000, 'sell_price' => 19800,
            'payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PENDING,
            'channel' => VipTransaction::CHANNEL_WEB,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function reply(array $data = []): \Closure
    {
        return fn ($request) => Http::response(['data' => $data + [
            'ref_id' => $request['ref_id'], 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
            'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-001', 'price' => 18000, 'buyer_last_saldo' => 50000,
        ]]);
    }

    private function fulfill(VipTransaction $t): VipTransaction
    {
        return app(OrderService::class)->fulfill($t->refresh());
    }

    // ---------------------------------------------------------------- sukses / gagal / pending

    public function test_success_sends_single_dev_testing_request_with_documented_signature(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply()]);

        $r = $this->fulfill($t);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $r->status);
        $this->assertSame($r->provider_ref_id, $r->trx_id);
        $this->assertSame('SN-001', $r->provider_sn);
        $this->assertSame('00', $r->provider_rc);
        $this->assertSame(50000, (int) $r->buyer_last_saldo);
        $this->assertSame(VipTransaction::DISPATCH_ACCEPTED, $r->dispatch_state);
        $this->assertSame(VipTransaction::PAY_PAID, $r->payment_status);   // pembayaran tidak disentuh fulfillment

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/transaction')
            && $req['testing'] === true
            && $req['username'] === 'devuser'
            && $req['buyer_sku_code'] === 'ML86'
            && $req['customer_no'] === '123456781234'
            && $req['max_price'] === 18000
            && $req['sign'] === md5('devuser' . 'devkey' . $req['ref_id']));
    }

    public function test_repeated_fulfill_never_sends_a_second_transaction(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply()]);

        $this->fulfill($t);
        $this->fulfill($t);
        $this->fulfill($t);
        $this->fulfill($t->fresh());

        Http::assertSentCount(1);
    }

    public function test_failed_after_formed_is_final_error_and_flags_attention_without_resend(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply(['status' => 'Gagal', 'rc' => '02', 'message' => 'Transaksi Gagal', 'sn' => ''])]);

        $r = $this->fulfill($t);
        $this->fulfill($t);

        $this->assertSame(VipTransaction::STATUS_ERROR, $r->status);
        $this->assertSame('02', $r->provider_rc);
        $this->assertNotNull($r->trx_id);
        $this->assertSame(VipTransaction::PAY_PAID, $r->payment_status);
        $this->assertNotEmpty(data_get($r->fresh()->meta, 'attention'));
        Http::assertSentCount(1);
    }

    public function test_pending_waits_then_webhook_completes_idempotently(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply(['status' => 'Pending', 'rc' => '03', 'sn' => '', 'message' => 'Transaksi Pending'])]);

        $r = $this->fulfill($t);
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $r->status);
        $this->assertNotNull($r->trx_id);
        Http::assertSentCount(1);

        $this->fulfill($t);   // sudah diterima: tidak ada pengiriman ulang
        Http::assertSentCount(1);

        $body = json_encode(['data' => [
            'ref_id' => $r->provider_ref_id, 'customer_no' => '123456781234', 'buyer_sku_code' => 'ML86',
            'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-LATE', 'price' => 18000, 'buyer_last_saldo' => 40000,
        ]]);

        $this->postWebhook($body)->assertOk()->assertJson(['message' => 'applied']);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->fresh()->status);
        $this->assertSame('SN-LATE', $t->fresh()->provider_sn);

        // callback duplikat & callback "Gagal" susulan tidak mengubah status final
        $this->postWebhook($body)->assertOk()->assertJson(['message' => 'duplicate']);
        $failBody = json_encode(['data' => ['ref_id' => $r->provider_ref_id, 'buyer_sku_code' => 'ML86', 'status' => 'Gagal', 'rc' => '02', 'message' => 'x']]);
        $this->postWebhook($failBody)->assertOk();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->fresh()->status);
        $this->assertSame(3, ProviderWebhookLog::where('ref_id', $r->provider_ref_id)->count());
    }

    // ---------------------------------------------------------------- timeout / retry

    public function test_timeout_is_ambiguous_and_recovers_with_the_same_ref_id_and_params(): void
    {
        $t = $this->trx($this->service());
        $calls = 0;
        $seen = [];
        Http::fake(function ($request) use (&$calls, &$seen) {
            $calls++;
            $seen[] = ['ref' => $request['ref_id'], 'sku' => $request['buyer_sku_code'], 'no' => $request['customer_no'], 'max' => $request['max_price']];

            if ($calls === 1) {
                throw new ConnectionException('timeout');
            }

            return Http::response(['data' => ['ref_id' => $request['ref_id'], 'customer_no' => $request['customer_no'], 'buyer_sku_code' => $request['buyer_sku_code'],
                'message' => 'Transaksi Sukses', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-RECOVERED', 'price' => 18000]]);
        });

        try {
            $this->fulfill($t);
            $this->fail('Timeout harus dilaporkan sebagai ambigu.');
        } catch (VipaymentDispatchBlockedException $e) {
            $this->assertTrue($e->needsResolution);
        }

        $t->refresh();
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->dispatch_state);
        $this->assertNotSame(VipTransaction::STATUS_ERROR, $t->status);   // bukan error palsu
        $this->assertNull($t->trx_id);
        $firstRef = $t->provider_ref_id;

        // < 60 detik: tidak boleh memanggil lagi (dokumentasi: race condition)
        $this->fulfill($t);
        $this->assertSame(1, $calls);

        $this->travel(61)->seconds();
        $r = $this->fulfill($t);   // cek status = kirim ulang order yang SAMA

        $this->assertSame(2, $calls);
        $this->assertSame($seen[0], $seen[1]);   // ref_id, sku, customer_no, max_price identik
        $this->assertSame($firstRef, $r->provider_ref_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $r->status);
        $this->assertSame('SN-RECOVERED', $r->provider_sn);
    }

    public function test_status_check_is_refused_after_80_days(): void
    {
        $t = $this->trx($this->service(), ['provider_ref_id' => 'FVR-OLD', 'meta' => ['provider_request' => [
            'ref_id' => 'FVR-OLD', 'buyer_sku_code' => 'ML86', 'customer_no' => '123456781234', 'max_price' => 18000,
        ], 'provider_dispatch' => ['state' => 'ambiguous', 'at' => now()->subDays(81)->toIso8601String()]]]);
        $t->created_at = now()->subDays(81);
        $t->save();
        Http::fake();

        $this->expectException(VipaymentDispatchBlockedException::class);
        try {
            $this->fulfill($t);
        } finally {
            Http::assertNothingSent();   // di atas 90 hari Digiflazz membuat transaksi BARU
        }
    }

    public function test_unreadable_response_is_ambiguous_not_error(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => Http::response('<html>bad gateway</html>', 502)]);

        try {
            $this->fulfill($t);
            $this->fail('harus ambigu');
        } catch (VipaymentDispatchBlockedException) {
        }

        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->fresh()->dispatch_state);
        $this->assertNotSame(VipTransaction::STATUS_ERROR, $t->fresh()->status);
    }

    // ---------------------------------------------------------------- RC mapping

    public function test_balance_shortage_keeps_pending_and_can_retry_with_same_ref_id(): void
    {
        $t = $this->trx($this->service());
        $n = 0;
        Http::fake(function ($request) use (&$n) {
            $n++;

            return $n === 1
                ? Http::response(['data' => ['ref_id' => $request['ref_id'], 'status' => 'Gagal', 'rc' => '44', 'message' => 'Saldo tidak cukup']], 400)
                : $this->reply()($request);
        });

        $this->fulfill($t);
        $t->refresh();
        $this->assertSame(VipTransaction::DISPATCH_BALANCE, $t->dispatch_state);
        $this->assertSame(VipTransaction::STATUS_PENDING, $t->status);
        $this->assertNull($t->trx_id);
        $ref = $t->provider_ref_id;

        $r = $this->fulfill($t);   // setelah deposit: ref_id & parameter tetap sama
        $this->assertSame($ref, $r->provider_ref_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $r->status);
        $this->assertSame(2, $n);
    }

    public function test_explicit_rejection_marks_error_without_transaction(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply(['status' => 'Gagal', 'rc' => '45', 'message' => 'IP tidak dikenali'])]);

        $r = $this->fulfill($t);

        $this->assertSame(VipTransaction::DISPATCH_REJECTED, $r->dispatch_state);
        $this->assertSame(VipTransaction::STATUS_ERROR, $r->status);
        $this->assertNull($r->trx_id);
    }

    public function test_duplicate_ref_id_rc49_is_held_as_ambiguous(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply(['status' => 'Gagal', 'rc' => '49', 'message' => 'Ref ID tidak unik'])]);

        try {
            $this->fulfill($t);
            $this->fail('harus ditahan');
        } catch (VipaymentDispatchBlockedException) {
        }

        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->fresh()->dispatch_state);
    }

    // ---------------------------------------------------------------- pembayaran & kunci

    public function test_unverified_manual_payment_never_triggers_a_topup(): void
    {
        Http::fake();

        foreach ([VipTransaction::PAY_AWAITING_VERIFICATION, VipTransaction::PAY_UNPAID, VipTransaction::PAY_FAILED, VipTransaction::PAY_EXPIRED] as $status) {
            $t = $this->trx($this->service(['code' => 'S-' . $status]), ['payment_status' => $status, 'status' => VipTransaction::STATUS_UNPAID]);

            try {
                $this->fulfill($t);
                $this->fail("{$status} tidak boleh lolos");
            } catch (VipaymentDispatchBlockedException) {
            }

            $this->assertNull($t->fresh()->trx_id);
        }

        Http::assertNothingSent();
    }

    public function test_fulfillment_disabled_blocks_everything(): void
    {
        config(['digiflazz.fulfillment_enabled' => false]);
        $t = $this->trx($this->service());
        Http::fake();

        $this->expectException(ProviderUnavailableException::class);
        try {
            $this->fulfill($t);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_production_mode_transactions_are_locked(): void
    {
        config(['digiflazz.mode' => 'production', 'digiflazz.allow_production' => true]);
        $t = $this->trx($this->service());
        Http::fake();

        try {
            $this->fulfill($t);
            $this->fail('harus terkunci');
        } catch (\Throwable) {
        }

        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- Digiflazz-only

    public function test_vipayment_and_unknown_provider_orders_are_refused_without_any_request(): void
    {
        Http::fake();
        $vip = $this->service(['provider' => 'vipayment', 'code' => 'V1']);

        foreach (['vipayment', 'unknown-provider'] as $provider) {
            $t = $this->trx($vip, ['provider' => $provider]);

            try {
                $this->fulfill($t);
                $this->fail("{$provider} harus ditolak");
            } catch (ProviderUnavailableException $e) {
                $this->assertStringNotContainsString('vip', mb_strtolower($e->getMessage()));   // pesan aman
            }
        }

        Http::assertNothingSent();
    }

    public function test_no_fallback_to_vipayment_when_digiflazz_fails(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => Http::response('boom', 500)]);

        try {
            $this->fulfill($t);
        } catch (VipaymentDispatchBlockedException) {
        }

        Http::assertSent(fn ($r) => str_contains($r->url(), 'digiflazz'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'vip-reseller'));
    }

    public function test_vipayment_client_is_dead_when_disabled(): void
    {
        Http::fake();
        $client = new VipaymentClient();

        foreach ([
            fn () => $client->profile(),
            fn () => $client->prepaidServices(),
            fn () => $client->gameServices(),
            fn () => $client->orderGame('X', 'Y'),
            fn () => $client->orderPrepaid('X', 'Y'),
            fn () => $client->status('game', 'T1'),
            fn () => $client->gameStock('X'),
            fn () => $client->gameNickname('mobile-legends', '1', '2'),
        ] as $call) {
            try {
                $call();
                $this->fail('VIPayment harus menolak');
            } catch (VipaymentDisabledException) {
            }
        }

        Http::assertNothingSent();
    }

    public function test_legacy_commands_and_webhook_are_noops_when_vipayment_disabled(): void
    {
        Http::fake();

        $this->artisan('vipayment:sync-services')->assertSuccessful();
        $this->artisan('vipayment:sync-stock')->assertSuccessful();
        $this->artisan('vipayment:reconcile')->assertSuccessful();
        $this->postJson('/webhooks/vipayment', ['trxid' => 'X'])->assertStatus(410);

        Http::assertNothingSent();
    }

    public function test_orders_can_only_be_created_for_digiflazz_skus_and_record_the_provider(): void
    {
        $vip = $this->service(['provider' => 'vipayment', 'code' => 'V1']);
        $dgf = $this->service(['code' => 'D1']);
        $orders = app(OrderService::class);

        try {
            $orders->draft($vip, ['target' => '1', 'zone' => '2']);
            $this->fail('SKU VIPayment tidak boleh bisa dipesan');
        } catch (\RuntimeException) {
        }

        $t = $orders->draft($dgf, ['target' => '12345678', 'zone' => '1234']);
        $this->assertSame('digiflazz', $t->provider);
        $this->assertSame(0, VipTransaction::where('provider', 'vipayment')->count());
    }

    public function test_listing_hides_legacy_vipayment_but_keeps_data(): void
    {
        $vip = $this->service(['provider' => 'vipayment', 'code' => 'V1']);
        $dgf = $this->service(['code' => 'D1']);

        $ids = VipService::listable()->pluck('id');
        $this->assertTrue($ids->contains($dgf->id));
        $this->assertFalse($ids->contains($vip->id));
        $this->assertNotNull(VipService::find($vip->id));   // data historis utuh
        $this->assertSame([], array_values(array_diff(VipService::fulfillableProviders(), ['digiflazz'])));
    }

    // ---------------------------------------------------------------- harga snapshot

    public function test_order_price_is_a_snapshot_and_ignores_later_catalog_changes(): void
    {
        $dgf = $this->service(['code' => 'D1']);
        $t = app(OrderService::class)->draft($dgf, ['target' => '12345678', 'zone' => '1234']);
        $sell = $t->sell_price;
        $cost = $t->cost_price;

        $dgf->update(['price_basic' => 99000, 'margin_value' => 50]);

        $t->refresh();
        $this->assertSame($sell, $t->sell_price);
        $this->assertSame($cost, $t->cost_price);
        $this->assertNotSame($sell, $dgf->fresh()->sell_price);
    }

    // ---------------------------------------------------------------- webhook keamanan

    private function postWebhook(string $body, ?string $signature = null, array $headers = [])
    {
        $signature ??= 'sha1=' . hash_hmac('sha1', $body, self::SECRET);

        return $this->call('POST', '/webhooks/digiflazz', [], [], [], $headers + [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE' => $signature,
            'HTTP_X_DIGIFLAZZ_EVENT' => 'update', 'HTTP_USER_AGENT' => 'Digiflazz-Hookshot',
        ], $body);
    }

    public function test_webhook_rejects_invalid_or_missing_signature_and_stores_nothing(): void
    {
        $t = $this->trx($this->service(), ['provider_ref_id' => 'FVR-1', 'trx_id' => 'FVR-1', 'status' => VipTransaction::STATUS_PROCESSING]);
        $body = json_encode(['data' => ['ref_id' => 'FVR-1', 'buyer_sku_code' => 'ML86', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'X']]);

        $this->postWebhook($body, 'sha1=deadbeef')->assertStatus(401);
        $this->postWebhook($body, '')->assertStatus(401);
        // body diubah setelah ditandatangani
        $this->postWebhook($body . ' ', 'sha1=' . hash_hmac('sha1', $body, self::SECRET))->assertStatus(401);

        $this->assertSame(VipTransaction::STATUS_PROCESSING, $t->fresh()->status);
        $this->assertSame(0, ProviderWebhookLog::count());
    }

    public function test_webhook_fails_closed_without_secret(): void
    {
        config(['digiflazz.webhook_secret' => '']);
        $body = json_encode(['data' => ['ref_id' => 'FVR-1']]);

        $this->postWebhook($body, 'sha1=' . hash_hmac('sha1', $body, ''))->assertStatus(503);
        $this->assertSame(0, ProviderWebhookLog::count());
    }

    public function test_webhook_ping_orphan_and_wrong_sku_are_harmless(): void
    {
        $t = $this->trx($this->service(), ['provider_ref_id' => 'FVR-2', 'trx_id' => 'FVR-2', 'status' => VipTransaction::STATUS_PROCESSING,
            'meta' => ['provider_request' => ['ref_id' => 'FVR-2', 'buyer_sku_code' => 'ML86', 'customer_no' => '1', 'max_price' => 1]]]);

        $this->postWebhook(json_encode(['sed' => 'abc', 'hook_id' => 'h1', 'hook' => ['url' => 'x']]))->assertOk()->assertJson(['message' => 'pong']);
        $this->postWebhook(json_encode(['data' => ['ref_id' => 'NOPE-1', 'status' => 'Sukses', 'rc' => '00']]))->assertOk();
        $this->assertSame('event:update|orphan', ProviderWebhookLog::where('ref_id', 'NOPE-1')->value('note'));

        // SKU tidak cocok dengan order kita -> diabaikan
        $this->postWebhook(json_encode(['data' => ['ref_id' => 'FVR-2', 'buyer_sku_code' => 'OTHER', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'Z']]))->assertOk()->assertJson(['message' => 'ignored']);
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $t->fresh()->status);
    }

    public function test_webhook_log_never_contains_credentials(): void
    {
        $t = $this->trx($this->service(), ['provider_ref_id' => 'FVR-3', 'trx_id' => 'FVR-3', 'status' => VipTransaction::STATUS_PROCESSING]);
        $this->postWebhook(json_encode(['data' => ['ref_id' => 'FVR-3', 'buyer_sku_code' => 'ML86', 'status' => 'Sukses', 'rc' => '00', 'sn' => 'S']]))->assertOk();

        $dump = json_encode(ProviderWebhookLog::all()->toArray()) . json_encode($t->fresh()->toArray());
        foreach (['devkey', 'prodkey', self::SECRET, 'sha1='] as $needle) {
            $this->assertStringNotContainsString($needle, $dump);
        }
    }

    public function test_reconcile_command_resends_nothing_for_final_or_unpaid_and_respects_disabled_flag(): void
    {
        Http::fake(['*' => $this->reply()]);
        $unpaid = $this->trx($this->service(['code' => 'U1']), ['payment_status' => VipTransaction::PAY_AWAITING_VERIFICATION, 'status' => VipTransaction::STATUS_UNPAID]);
        $unpaid->created_at = now()->subHour();
        $unpaid->save();

        $this->artisan('digiflazz:reconcile')->assertSuccessful();
        Http::assertNothingSent();

        config(['digiflazz.fulfillment_enabled' => false]);
        $paid = $this->trx($this->service(['code' => 'P1']));
        $paid->created_at = now()->subHour();
        $paid->save();
        $this->artisan('digiflazz:reconcile')->assertSuccessful();
        Http::assertNothingSent();

        config(['digiflazz.fulfillment_enabled' => true]);
        $this->artisan('digiflazz:reconcile')->assertSuccessful();
        Http::assertSentCount(1);   // hanya yang lunas
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $paid->fresh()->status);
        $this->assertNull($unpaid->fresh()->trx_id);
    }

    // ---------------------------------------------------------------- hardening webhook

    public function test_stale_or_concurrent_callback_never_overwrites_final_transaction_metadata_or_resends_email(): void
    {
        Mail::fake();
        $t = $this->trx($this->service(), ['customer_email' => 'buyer@example.com']);
        Http::fake(['*' => $this->reply(['status' => 'Pending', 'rc' => '03', 'sn' => '', 'message' => 'Transaksi Pending'])]);

        $r = $this->fulfill($t);
        $stale = VipTransaction::findOrFail($r->id);
        $svc = app(DigiflazzFulfillmentService::class);

        $first = $svc->applyCallback($r, [
            'ref_id' => $r->provider_ref_id,
            'customer_no' => '123456781234',
            'buyer_sku_code' => 'ML86',
            'status' => 'Sukses',
            'rc' => '00',
            'sn' => 'SN-FINAL',
            'message' => 'Transaksi Sukses',
            'price' => 18000,
            'buyer_last_saldo' => 45000,
        ]);

        $this->assertSame('applied', $first);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);

        // Simulasi race condition: objek model kedua masih membawa status non-final (stale)
        $second = $svc->applyCallback($stale, [
            'ref_id' => $r->provider_ref_id,
            'customer_no' => '123456781234',
            'buyer_sku_code' => 'ML86',
            'status' => 'Gagal',
            'rc' => '02',
            'sn' => 'SN-STALE',
            'message' => 'Callback terlambat',
            'price' => 18000,
            'buyer_last_saldo' => 1000,
        ]);

        $this->assertSame('duplicate', $second);

        $final = $r->fresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $final->status);
        $this->assertSame('00', $final->provider_rc);
        $this->assertSame('SN-FINAL', $final->provider_sn);
        $this->assertSame('Transaksi Sukses', $final->provider_message);
        $this->assertSame(45000, (int) $final->buyer_last_saldo);
        $this->assertSame('00', data_get($final->meta, 'provider_dispatch.rc'));
        Mail::assertSentCount(1);
    }

    public function test_stale_callback_after_final_error_does_not_clear_attention_metadata(): void
    {
        Mail::fake();
        $t = $this->trx($this->service(), ['customer_email' => 'buyer@example.com']);
        Http::fake(['*' => $this->reply(['status' => 'Pending', 'rc' => '03', 'sn' => '', 'message' => 'Pending'])]);

        $r = $this->fulfill($t);
        $stale = VipTransaction::findOrFail($r->id);
        $svc = app(DigiflazzFulfillmentService::class);

        $this->assertSame('applied', $svc->applyCallback($r, [
            'ref_id' => $r->provider_ref_id,
            'customer_no' => '123456781234',
            'buyer_sku_code' => 'ML86',
            'status' => 'Gagal',
            'rc' => '02',
            'sn' => '',
            'message' => 'Transaksi Gagal',
        ]));

        $this->assertNotEmpty(data_get($r->fresh()->meta, 'attention'));

        $this->assertSame('duplicate', $svc->applyCallback($stale, [
            'ref_id' => $r->provider_ref_id,
            'customer_no' => '123456781234',
            'buyer_sku_code' => 'ML86',
            'status' => 'Pending',
            'rc' => '03',
            'sn' => '',
            'message' => 'Callback pending terlambat',
        ]));

        $final = $r->fresh();
        $this->assertSame(VipTransaction::STATUS_ERROR, $final->status);
        $this->assertSame('02', $final->provider_rc);
        $this->assertNotEmpty(data_get($final->meta, 'attention'));
        Mail::assertSentCount(1);
    }

    public function test_rc_39_process_is_mapped_to_processing_not_failed(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply(['status' => 'Process', 'rc' => '39', 'sn' => '', 'message' => 'Transaksi sedang diproses'])]);

        $r = $this->fulfill($t);

        $this->assertSame(VipTransaction::STATUS_PROCESSING, $r->status);
        $this->assertSame('39', $r->provider_rc);
        $this->assertNotNull($r->trx_id);
        $this->assertNotSame(VipTransaction::STATUS_ERROR, $r->status);

        // Webhook susulan dengan RC 39 (Process) tetap menjaga status processing, lalu Sukses menyelesaikan transaksi
        $processBody = json_encode(['data' => [
            'ref_id' => $r->provider_ref_id, 'customer_no' => '123456781234', 'buyer_sku_code' => 'ML86',
            'status' => 'Process', 'rc' => '39', 'sn' => '', 'message' => 'Masih diproses',
        ]]);
        $this->postWebhook($processBody)->assertOk()->assertJson(['message' => 'duplicate']);
        $this->assertSame(VipTransaction::STATUS_PROCESSING, $r->fresh()->status);

        $doneBody = json_encode(['data' => [
            'ref_id' => $r->provider_ref_id, 'customer_no' => '123456781234', 'buyer_sku_code' => 'ML86',
            'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-AFTER-39', 'message' => 'Transaksi Sukses',
        ]]);
        $this->postWebhook($doneBody)->assertOk()->assertJson(['message' => 'applied']);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $r->fresh()->status);
        $this->assertSame('SN-AFTER-39', $r->fresh()->provider_sn);
    }

    public function test_webhook_validates_customer_no_against_frozen_provider_request_without_breaking_recovery(): void
    {
        $t = $this->trx($this->service());
        Http::fake(function () {
            throw new ConnectionException('timeout');
        });

        try {
            $this->fulfill($t);
            $this->fail('Timeout harus menghasilkan status ambigu.');
        } catch (VipaymentDispatchBlockedException) {
        }

        $t->refresh();
        $this->assertSame(VipTransaction::DISPATCH_AMBIGUOUS, $t->dispatch_state);

        // customer_no tidak cocok atau kosong harus diabaikan
        $wrongCustomerBody = json_encode(['data' => [
            'ref_id' => $t->provider_ref_id, 'customer_no' => '999999999999', 'buyer_sku_code' => 'ML86',
            'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-WRONG', 'message' => 'Sukses',
        ]]);
        $this->postWebhook($wrongCustomerBody)->assertOk()->assertJson(['message' => 'ignored']);

        $emptyCustomerBody = json_encode(['data' => [
            'ref_id' => $t->provider_ref_id, 'customer_no' => '', 'buyer_sku_code' => 'ML86',
            'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-EMPTY', 'message' => 'Sukses',
        ]]);
        $this->postWebhook($emptyCustomerBody)->assertOk()->assertJson(['message' => 'ignored']);

        $this->assertSame(VipTransaction::STATUS_PENDING, $t->fresh()->status);
        $this->assertNull($t->fresh()->provider_sn);

        // Webhook pemulihan dengan customer_no yang cocok tetap berhasil memulihkan transaksi ambigu
        $validBody = json_encode(['data' => [
            'ref_id' => $t->provider_ref_id, 'customer_no' => '123456781234', 'buyer_sku_code' => 'ML86',
            'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-RECOVERED', 'message' => 'Transaksi Sukses',
        ]]);
        $this->postWebhook($validBody)->assertOk()->assertJson(['message' => 'applied']);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->fresh()->status);
        $this->assertSame('SN-RECOVERED', $t->fresh()->provider_sn);
    }

    public function test_webhook_log_preserves_create_and_update_events_without_sensitive_data(): void
    {
        $t = $this->trx($this->service());
        Http::fake(['*' => $this->reply(['status' => 'Pending', 'rc' => '03', 'sn' => '', 'message' => 'Pending'])]);

        $r = $this->fulfill($t);

        $createBody = json_encode(['data' => [
            'ref_id' => $r->provider_ref_id, 'customer_no' => '123456781234', 'buyer_sku_code' => 'ML86',
            'status' => 'Pending', 'rc' => '39', 'sn' => '', 'message' => 'Process',
        ]]);
        $this->postWebhook($createBody, null, ['HTTP_X_DIGIFLAZZ_EVENT' => 'create'])
            ->assertOk()
            ->assertJson(['message' => 'applied']);

        $updateBody = json_encode(['data' => [
            'ref_id' => $r->provider_ref_id, 'customer_no' => '123456781234', 'buyer_sku_code' => 'ML86',
            'status' => 'Sukses', 'rc' => '00', 'sn' => 'SN-EVT', 'message' => 'Transaksi Sukses',
        ]]);
        $this->postWebhook($updateBody, null, ['HTTP_X_DIGIFLAZZ_EVENT' => 'update'])
            ->assertOk()
            ->assertJson(['message' => 'applied']);

        $this->postWebhook($updateBody, null, ['HTTP_X_DIGIFLAZZ_EVENT' => 'update'])
            ->assertOk()
            ->assertJson(['message' => 'duplicate']);

        $logs = ProviderWebhookLog::where('ref_id', $r->provider_ref_id)->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame('event:create|applied', $logs[0]->note);
        $this->assertTrue($logs[0]->applied);
        $this->assertSame('event:update|applied', $logs[1]->note);
        $this->assertTrue($logs[1]->applied);
        $this->assertSame('event:update|duplicate', $logs[2]->note);
        $this->assertFalse($logs[2]->applied);

        $dump = json_encode($logs->toArray());
        foreach (['devkey', 'prodkey', self::SECRET, 'sha1='] as $needle) {
            $this->assertStringNotContainsString($needle, $dump);
        }
        $this->assertTrue($logs->every(fn (ProviderWebhookLog $l) => $l->signature_header === null));
    }

    public function test_transaction_updater_apply_skips_before_save_and_preserves_timestamps_for_final_transaction(): void
    {
        Mail::fake();

        $t = $this->trx($this->service(), [
            'customer_email' => 'buyer@example.com',
            'provider_ref_id' => 'FVR-FINAL-IMMUTABLE',
            'trx_id' => 'FVR-FINAL-IMMUTABLE',
            'status' => VipTransaction::STATUS_PROCESSING,
        ]);

        // Ambil salinan stale (masih processing di memori) sebelum baris difinalkan di DB.
        $stale = VipTransaction::findOrFail($t->id);

        $frozenTime = now()->subMinutes(10)->startOfSecond();
        $frozenMeta = [
            'provider_request' => ['ref_id' => 'FVR-FINAL-IMMUTABLE', 'buyer_sku_code' => 'ML86', 'customer_no' => '123456781234'],
            'provider_dispatch' => ['state' => VipTransaction::DISPATCH_ACCEPTED, 'rc' => '00'],
        ];

        DB::table('vip_transactions')->where('id', $t->id)->update([
            'status' => VipTransaction::STATUS_SUCCESS,
            'provider_rc' => '00',
            'provider_sn' => 'SN-IMMUTABLE',
            'provider_message' => 'Transaksi Sukses',
            'buyer_last_saldo' => 75000,
            'meta' => json_encode($frozenMeta),
            'last_status_at' => $frozenTime->format('Y-m-d H:i:s'),
            'updated_at' => $frozenTime->format('Y-m-d H:i:s'),
        ]);

        $beforeSaveCalled = false;

        app(TransactionUpdater::class)->apply(
            $stale,
            ['status' => VipTransaction::STATUS_ERROR, 'note' => 'Gagal terlambat', 'price' => 99999],
            function (VipTransaction $fresh) use (&$beforeSaveCalled) {
                $beforeSaveCalled = true;
                $fresh->provider_rc = '02';
                $fresh->provider_sn = 'SN-OVERWRITTEN';
                $fresh->provider_message = 'Tertimpa';
                $fresh->buyer_last_saldo = 1;
                $fresh->meta = ['overwritten' => true];
            }
        );

        $this->assertFalse($beforeSaveCalled);

        $after = VipTransaction::findOrFail($t->id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $after->status);
        $this->assertSame($frozenMeta, $after->meta);
        $this->assertSame('00', $after->provider_rc);
        $this->assertSame('SN-IMMUTABLE', $after->provider_sn);
        $this->assertSame('Transaksi Sukses', $after->provider_message);
        $this->assertSame(75000, (int) $after->buyer_last_saldo);
        $this->assertSame($frozenTime->format('Y-m-d H:i:s'), $after->last_status_at?->format('Y-m-d H:i:s'));
        $this->assertSame($frozenTime->format('Y-m-d H:i:s'), $after->updated_at?->format('Y-m-d H:i:s'));
        Mail::assertNothingSent();
    }
}
