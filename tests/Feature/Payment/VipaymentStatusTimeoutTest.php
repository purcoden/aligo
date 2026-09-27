<?php

namespace Tests\Feature\Payment;

use App\Http\Controllers\VipTransactionController;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\VipaymentClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Timeout khusus verifikasi status dari webhook real-time (20 dtk, lihat
 * config('vipayment.webhook_status_timeout')) HARUS hanya berlaku pada jalur
 * webhook itu sendiri. Order/dispatch, polling cron, replay orphan (cron
 * maupun yang dipicu OrderService), dan tombol admin "Tarik Status" tetap
 * memakai 'timeout' biasa (60 dtk) — lihat audit latency status.
 */
class VipaymentStatusTimeoutTest extends TestCase
{
    use BuildsPaymentFixtures;

    /** @var array<int, mixed> Nilai 'timeout' guzzle dari tiap request bertipe status ke provider. */
    private array $statusTimeouts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        $this->statusTimeouts = [];
    }

    /** Http::fake yang merekam opsi 'timeout' guzzle untuk tiap panggilan type=status. */
    private function fakeProviderCapturingTimeout(string $status = 'success'): void
    {
        Http::fake(function (Request $request, array $options) use ($status) {
            if (($request['type'] ?? null) === 'status') {
                $this->statusTimeouts[] = $options['timeout'] ?? null;

                return Http::response(['result' => true, 'data' => [[
                    'trxid' => $request['trxid'], 'status' => $status, 'note' => 'dari status API',
                ]]], 200);
            }

            if (($request['type'] ?? null) === 'order') {
                return Http::response(['result' => true, 'data' => [
                    'trxid' => 'TRX00001', 'status' => 'waiting', 'price' => 10000,
                ]], 200);
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });
    }

    private function signature(): string
    {
        return md5('test-id' . 'test-key');
    }

    private function sendWebhook(string $trxId, string $status): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/webhooks/vipayment', ['data' => ['trxid' => $trxId, 'status' => $status]], [
            'X-Client-Signature' => $this->signature(),
        ]);
    }

    // --- VipaymentClient::status() sendiri -------------------------------------------

    public function test_status_without_explicit_timeout_uses_the_default_sixty_seconds(): void
    {
        $this->fakeProviderCapturingTimeout();

        app(VipaymentClient::class)->status('game', 'TRX1');

        $this->assertSame([60], $this->statusTimeouts);
    }

    public function test_status_with_explicit_timeout_forwards_it_to_the_http_client(): void
    {
        $this->fakeProviderCapturingTimeout();

        app(VipaymentClient::class)->status('game', 'TRX1', 20);

        $this->assertSame([20], $this->statusTimeouts);
    }

    // --- Caller yang HARUS tetap 60 dtk -----------------------------------------------

    public function test_poll_open_transactions_still_uses_sixty_seconds(): void
    {
        $this->fakeProviderCapturingTimeout('waiting');

        $t = $this->paidTransaction(['trx_id' => 'TRX-POLL', 'status' => VipTransaction::STATUS_WAITING]);
        DB::table('vip_transactions')->where('id', $t->id)->update(['created_at' => now()->subMinutes(5)]);

        app(Reconciler::class)->pollOpenTransactions();

        $this->assertSame([60], $this->statusTimeouts);
    }

    public function test_replay_orphans_for_triggered_from_fulfill_still_uses_sixty_seconds(): void
    {
        Mail::fake();
        $this->fakeProviderCapturingTimeout('waiting');

        // Callback tiba sebelum trx_id tersimpan: tercatat yatim.
        $this->sendWebhook('TRX00001', 'success')->assertOk();

        $t = $this->paidTransaction();
        app(OrderService::class)->fulfill($t); // memicu replayEarlyCallbacks() -> replayOrphansFor()

        $this->assertSame([60], $this->statusTimeouts, 'replayOrphansFor() (dipicu fulfill) tidak boleh memakai timeout webhook.');
    }

    public function test_cron_orphan_replay_still_uses_sixty_seconds(): void
    {
        $this->fakeProviderCapturingTimeout('success');

        VipWebhookLog::create([
            'trx_id' => 'TRX-ORPHAN', 'status' => 'success', 'payload' => ['trxid' => 'TRX-ORPHAN', 'status' => 'success'],
            'ip' => '127.0.0.1', 'signature_valid' => true, 'matched' => false,
        ]);
        $this->paidTransaction(['trx_id' => 'TRX-ORPHAN', 'status' => VipTransaction::STATUS_WAITING]);

        app(Reconciler::class)->replayOrphanWebhooks();

        $this->assertSame([60], $this->statusTimeouts);
    }

    public function test_admin_refresh_still_uses_sixty_seconds(): void
    {
        $this->fakeProviderCapturingTimeout('success');

        $t = $this->paidTransaction(['trx_id' => 'TRX-ADMIN', 'status' => VipTransaction::STATUS_WAITING]);

        app(VipTransactionController::class)->refresh($t, app(VipaymentClient::class), app(Reconciler::class));

        $this->assertSame([60], $this->statusTimeouts);
    }

    // --- Caller yang HARUS memakai timeout webhook (20 dtk) ---------------------------

    public function test_realtime_webhook_status_verification_uses_the_short_webhook_timeout(): void
    {
        $this->fakeProviderCapturingTimeout('success');

        $t = $this->paidTransaction(['trx_id' => 'TRX-WEBHOOK', 'status' => VipTransaction::STATUS_WAITING]);

        $this->sendWebhook('TRX-WEBHOOK', 'success')->assertOk();

        $this->assertSame([20], $this->statusTimeouts);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->refresh()->status);
    }

    // --- Perilaku end-to-end -----------------------------------------------------------

    public function test_webhook_success_with_provider_success_finalizes_the_transaction(): void
    {
        $this->fakeProviderCapturingTimeout('success');
        $t = $this->paidTransaction(['trx_id' => 'TRX-OK', 'status' => VipTransaction::STATUS_WAITING]);

        $this->sendWebhook('TRX-OK', 'success')->assertOk();

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->refresh()->status);
    }

    public function test_webhook_success_payload_with_provider_still_processing_does_not_finalize(): void
    {
        $this->fakeProviderCapturingTimeout('processing');
        $t = $this->paidTransaction(['trx_id' => 'TRX-STILL', 'status' => VipTransaction::STATUS_WAITING]);

        // Diverifikasi dan diterapkan (bukan gagal), hanya hasilnya bukan success.
        $this->sendWebhook('TRX-STILL', 'success')->assertStatus(200);

        $this->assertSame(VipTransaction::STATUS_PROCESSING, $t->refresh()->status, 'Klaim success di payload tidak dipercaya.');
    }

    public function test_provider_unreachable_within_short_timeout_returns_503_and_makes_no_fake_status(): void
    {
        $t = $this->paidTransaction(['trx_id' => 'TRX-TIMEOUT', 'status' => VipTransaction::STATUS_WAITING]);

        Http::fake(function (Request $request) {
            if (($request['type'] ?? null) === 'status') {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });

        $this->sendWebhook('TRX-TIMEOUT', 'success')->assertStatus(503);

        $t->refresh();
        $this->assertSame(VipTransaction::STATUS_WAITING, $t->status, 'Tidak boleh menjadi success dari payload webhook saat provider timeout.');
        $this->assertFalse(VipWebhookLog::where('trx_id', 'TRX-TIMEOUT')->first()->matched);
    }

    public function test_retry_after_timeout_eventually_succeeds_without_duplicate_effects(): void
    {
        Mail::fake();
        $t = $this->paidTransaction(['trx_id' => 'TRX-RETRY', 'status' => VipTransaction::STATUS_WAITING, 'customer_email' => 'buyer@example.test']);

        // Http::fake menumpuk stub dan yang PERTAMA didaftarkan yang menang untuk
        // request yang cocok — closure didaftarkan sekali, perilakunya diubah lewat
        // properti mutable $providerDown (sama seperti pola BuildsPaymentFixtures::fakeProvider()).
        $providerDown = true;

        Http::fake(function (Request $request) use (&$providerDown) {
            if (($request['type'] ?? null) === 'status') {
                if ($providerDown) {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }

                return Http::response(['result' => true, 'data' => [[
                    'trxid' => $request['trxid'], 'status' => 'success',
                ]]], 200);
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });

        // Percobaan pertama: provider tidak terjangkau dalam jendela timeout webhook.
        $this->sendWebhook('TRX-RETRY', 'success')->assertStatus(503);

        $this->assertSame(VipTransaction::STATUS_WAITING, $t->refresh()->status);
        $this->assertSame(0, CustomerFulfillmentResult::count());

        // Provider mengirim ulang webhook (retry Tripay/VIP karena 503): kali ini berhasil.
        $providerDown = false;

        $this->sendWebhook('TRX-RETRY', 'success')->assertOk();

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->refresh()->status);
        $this->assertSame(1, CustomerFulfillmentResult::count(), 'Hasil pelanggan tercatat sekali walau percobaan pertama timeout.');
        Mail::assertSentTimes(OrderStatusUpdatedMail::class, 1);
    }

    public function test_duplicate_webhook_after_success_is_idempotent(): void
    {
        Mail::fake();
        $this->fakeProviderCapturingTimeout('success');
        $t = $this->paidTransaction(['trx_id' => 'TRX-DUP', 'status' => VipTransaction::STATUS_WAITING, 'customer_email' => 'buyer@example.test']);

        $this->sendWebhook('TRX-DUP', 'success')->assertOk();
        $this->sendWebhook('TRX-DUP', 'success')->assertOk();
        $this->sendWebhook('TRX-DUP', 'success')->assertOk();

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->refresh()->status);
        $this->assertSame(1, CustomerFulfillmentResult::count(), 'Hasil pelanggan tidak boleh dobel walau webhook diulang.');
        Mail::assertSentTimes(OrderStatusUpdatedMail::class, 1);
    }
}
