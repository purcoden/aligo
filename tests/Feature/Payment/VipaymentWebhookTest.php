<?php

namespace Tests\Feature\Payment;

use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Models\VipWebhookLog;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Callback VIP Reseller. Signature-nya token statis (md5 id+key), jadi isi
 * callback hanya PEMICU: status yang diterapkan selalu hasil endpoint status.
 */
class VipaymentWebhookTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
    }

    private function signature(): string
    {
        return md5('test-id' . 'test-key');
    }

    /** @param array<string, mixed> $row */
    private function sendCallback(array $row, ?string $signature = null)
    {
        $headers = $signature === null ? [] : ['X-Client-Signature' => $signature];

        return $this->postJson('/webhooks/vipayment', ['data' => $row], $headers);
    }

    private function openTransaction(string $trxId = 'TRX1'): VipTransaction
    {
        return $this->paidTransaction(['trx_id' => $trxId, 'status' => VipTransaction::STATUS_WAITING]);
    }

    // 6. Signature invalid -------------------------------------------------------

    public function test_invalid_or_missing_signature_is_rejected_and_never_stored(): void
    {
        $this->fakeProvider('accept', 'success');
        $t = $this->openTransaction();

        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], 'salah')->assertStatus(401);
        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'])->assertStatus(401);
        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], md5('test-id'))->assertStatus(401);

        $this->assertSame(0, VipWebhookLog::count(), 'Callback tanpa signature valid tidak boleh disimpan.');
        $this->assertSame(0, $this->statusCalls);
        $this->assertSame(VipTransaction::STATUS_WAITING, $t->refresh()->status);
    }

    // 7. trx_id / reference salah -------------------------------------------------

    public function test_unknown_trx_id_changes_nothing_and_does_not_query_the_provider(): void
    {
        $this->fakeProvider('accept', 'success');
        $t = $this->openTransaction('TRX1');

        $this->sendCallback(['trxid' => 'TRX-BUKAN-MILIK-KITA', 'status' => 'success'], $this->signature())
            ->assertOk();

        $this->assertSame(VipTransaction::STATUS_WAITING, $t->refresh()->status);
        $this->assertSame(0, $this->statusCalls);
        $this->assertFalse((bool) VipWebhookLog::first()->matched);
    }

    public function test_malformed_or_missing_trx_id_is_rejected(): void
    {
        $this->fakeProvider('accept', 'success');

        $this->sendCallback(['status' => 'success'], $this->signature())->assertStatus(422);
        $this->sendCallback(['trxid' => str_repeat('A', 200), 'status' => 'success'], $this->signature())->assertStatus(422);
        $this->sendCallback(['trxid' => "TRX1'; DROP TABLE x;--", 'status' => 'success'], $this->signature())->assertStatus(422);
    }

    // 9. Status provider berbeda dengan callback ----------------------------------

    public function test_forged_success_cannot_override_the_real_provider_status(): void
    {
        $this->fakeProvider('accept', 'error'); // kenyataan: provider melaporkan gagal
        $t = $this->openTransaction();

        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], $this->signature())->assertOk();

        $this->assertSame(VipTransaction::STATUS_ERROR, $t->refresh()->status);
        $this->assertSame(1, $this->statusCalls);
    }

    public function test_callback_claiming_success_while_provider_still_waiting_stays_waiting(): void
    {
        $this->fakeProvider('accept', 'waiting');
        $t = $this->openTransaction();

        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], $this->signature())->assertOk();

        $this->assertSame(VipTransaction::STATUS_WAITING, $t->refresh()->status);
    }

    public function test_provider_unreachable_means_callback_is_not_applied_and_is_retried(): void
    {
        $this->fakeProvider('status_down');
        $t = $this->openTransaction();

        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], $this->signature())->assertStatus(503);

        $this->assertSame(VipTransaction::STATUS_WAITING, $t->refresh()->status);
        $this->assertFalse((bool) VipWebhookLog::first()->matched);
    }

    // 8. Callback berulang / idempotensi ------------------------------------------

    public function test_verified_callback_applies_once_and_repeats_are_idempotent(): void
    {
        $this->fakeProvider('accept', 'success');
        $t = $this->openTransaction();

        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], $this->signature())->assertOk();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->refresh()->status);
        $this->assertSame(1, $this->statusCalls);

        // Callback yang sama lagi, bahkan yang mencoba memundurkan status.
        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'success'], $this->signature())->assertOk();
        $this->sendCallback(['trxid' => 'TRX1', 'status' => 'error'], $this->signature())->assertOk();

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->refresh()->status);
        $this->assertSame(1, $this->statusCalls, 'Transaksi final tidak perlu diverifikasi ulang.');
    }

    // Race: callback mendahului penyimpanan trx_id ------------------------------

    public function test_orphan_callback_is_applied_right_after_the_order_response_without_waiting_for_cron(): void
    {
        Mail::fake();
        $this->fakeProvider('accept', 'success');

        // Provider mengirim callback sementara request order masih berjalan:
        // trx_id (TRX00001, balasan order pertama) belum ada di DB -> yatim.
        $this->sendCallback(['trxid' => 'TRX00001', 'status' => 'success'], $this->signature())->assertOk();
        $this->assertFalse(VipWebhookLog::first()->matched);

        $t = $this->paidTransaction();

        app(OrderService::class)->fulfill($t);

        $t->refresh();
        $this->assertSame('TRX00001', $t->trx_id);
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->status, 'Final dari status provider, tanpa menunggu cron orphans.');
        $this->assertNotNull(CustomerFulfillmentResult::where('vip_transaction_id', $t->id)->first(), 'Hasil pelanggan ikut tersimpan.');
        $this->assertTrue(VipWebhookLog::first()->matched);
        $this->assertSame(1, $this->orderCalls, 'Replay tidak boleh mengirim order VIP.');
        $this->assertSame(1, $this->statusCalls, 'Diverifikasi ke provider satu kali.');
    }

    public function test_early_replay_uses_the_provider_status_not_the_callback_payload(): void
    {
        Mail::fake();
        $this->fakeProvider('accept', 'waiting');

        $this->sendCallback(['trxid' => 'TRX00001', 'status' => 'success'], $this->signature())->assertOk();
        $t = $this->paidTransaction();

        app(OrderService::class)->fulfill($t);

        $this->assertSame(VipTransaction::STATUS_WAITING, $t->refresh()->status, 'Klaim success di callback tidak dipercaya.');
        $this->assertNull(CustomerFulfillmentResult::where('vip_transaction_id', $t->id)->first());
    }

    public function test_replay_is_idempotent_and_never_dispatches_a_second_order(): void
    {
        Mail::fake();
        $this->fakeProvider('accept', 'success');

        $this->sendCallback(['trxid' => 'TRX00001', 'status' => 'success'], $this->signature())->assertOk();
        $t = $this->paidTransaction();

        $orders = app(OrderService::class);
        $orders->fulfill($t);
        $orders->fulfill($t->refresh());                                            // fulfill ulang: trx_id sudah ada
        app(Reconciler::class)->replayOrphanWebhooks();                             // cron orphans: log sudah matched
        $this->assertFalse(app(Reconciler::class)->replayOrphansFor($t->refresh())); // transaksi final

        $this->assertSame(1, $this->orderCalls);
        $this->assertSame(1, $this->statusCalls, 'Tidak ada verifikasi/replay berulang.');
        $this->assertSame(1, CustomerFulfillmentResult::where('vip_transaction_id', $t->id)->count());
    }

    public function test_early_replay_failure_does_not_break_fulfill_and_leaves_the_log_for_cron(): void
    {
        Mail::fake();
        $this->fakeProvider('accept', 'success');

        $this->sendCallback(['trxid' => 'TRX00001', 'status' => 'success'], $this->signature())->assertOk();
        $t = $this->paidTransaction();

        // Order sukses, tetapi endpoint status tidak terjangkau saat replay.
        $this->fakeProvider('status_down', 'success');
        Http::fake(function ($request) {
            if (($request['type'] ?? null) === 'order') {
                return Http::response(['result' => true, 'data' => ['trxid' => 'TRX00001', 'status' => 'waiting', 'price' => 10000]], 200);
            }

            throw new \Illuminate\Http\Client\ConnectionException('down');
        });

        app(OrderService::class)->fulfill($t);

        $t->refresh();
        $this->assertSame('TRX00001', $t->trx_id);
        $this->assertSame(VipTransaction::STATUS_WAITING, $t->status);
        $this->assertFalse(VipWebhookLog::first()->matched, 'Tetap yatim untuk diputar cron.');
    }

    public function test_orphan_replay_also_verifies_against_the_provider(): void
    {
        $this->fakeProvider('accept', 'error');

        // Callback datang SEBELUM trx_id tersimpan: tercatat sebagai yatim.
        $this->sendCallback(['trxid' => 'TRX-LATE', 'status' => 'success'], $this->signature())->assertOk();
        $t = $this->openTransaction('TRX-LATE');

        app(\App\Services\Vipayment\Reconciler::class)->replayOrphanWebhooks();

        $this->assertSame(VipTransaction::STATUS_ERROR, $t->refresh()->status, 'Yang dipakai status provider, bukan isi callback.');
    }
}
