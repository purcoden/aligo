<?php

namespace Tests\Feature\Fulfillment;

use App\Mail\OpsAlertMail;
use App\Mail\OrderFulfilledMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\FulfillmentOutcome;
use App\Services\Payment\OrderAttention;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\TransactionUpdater;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsFulfillmentFixtures;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Hasil pesanan untuk pelanggan harus terbentuk dari SEMUA jalur fulfillment
 * yang membuat status `success`: respons order, webhook, dan polling.
 */
class FulfillmentResultFlowTest extends TestCase
{
    use BuildsPaymentFixtures;
    use BuildsFulfillmentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        $this->makeService(10, 182, 'PLN100', 'prepaid', ['type' => 'token-pln'], 'PLN 100.000');
        $this->makeService(20, 1, 'ML5_0-S1A', 'game', [], '5 Diamonds');
        $this->makeService(30, 99, 'STEAM60-S1', 'game', [], 'IDR 60.000 STEAM');
        $this->makeService(40, 32, 'CAPCUTPRIVATE7D-S1', 'game', [], 'CapCut Private 7 Hari');
        $this->makeService(50, 164, 'TDU13', 'prepaid', ['type' => 'paket-internet'], 'Telkomsel Data 1 GB 3 Hari');
        $this->makeService(70, 40, 'DISNEY1BLN-S1', 'game', [], 'Disney+ Hotstar 1 Bulan');
        $this->makeService(80, 106, 'NTFLXSHARE30DGAR28D-S2', 'game', [], 'Netflix Profile Sharing');
    }

    private function stored(VipTransaction $t): ?CustomerFulfillmentResult
    {
        return CustomerFulfillmentResult::where('vip_transaction_id', $t->getKey())->first();
    }

    private function api(VipTransaction $t, bool $authorized = true): array
    {
        return app(CustomerFulfillmentPresenter::class)->forApi($t->fresh(), $authorized);
    }

    // ---- 1. langsung success dari respons order (BUG-09) ---------------------------

    public function test_immediate_success_from_the_order_response_writes_the_result_and_emails_it(): void
    {
        $this->fakeProviderWithNotes('success', self::PLN_NOTE);
        $t = $this->orderFor(10, 'PLN100', 'PLN 100.000', ['kind' => 'prepaid', 'target' => '123456789012']);

        app(OrderService::class)->fulfill($t);

        $t->refresh();
        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->status);

        $row = $this->stored($t);
        $this->assertNotNull($row);
        $this->assertSame('TOKEN', $row->result_type);
        $this->assertSame('ready', $row->state);
        $this->assertSame(self::PLN_TOKEN, $row->result_payload['token']);

        // Email hasil terkirim sekali; "sedang diproses" tidak menambah noise.
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
        Mail::assertNotSent(OrderFulfilledMail::class);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) {
            $html = $mail->render();

            return str_contains($html, self::PLN_TOKEN) && str_contains($html, 'Lihat Hasil Pesanan');
        });
    }

    public function test_order_response_that_is_still_waiting_keeps_the_old_processing_email_and_writes_no_result(): void
    {
        $this->fakeProviderWithNotes('waiting');
        $t = $this->orderFor(10, 'PLN100', 'PLN 100.000', ['kind' => 'prepaid']);

        app(OrderService::class)->fulfill($t);

        $this->assertNull($this->stored($t));
        Mail::assertSent(OrderFulfilledMail::class, 1);
        Mail::assertNotSent(OrderStatusUpdatedMail::class);
    }

    // ---- 2. webhook -------------------------------------------------------------

    public function test_webhook_success_writes_the_result_once_and_emails_once(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', self::PLN_NOTE);
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);

        $payload = ['data' => [['trxid' => $t->trx_id, 'status' => 'success']]];
        $this->postJson('/webhooks/vipayment', $payload, ['X-Client-Signature' => $this->signature()])->assertOk();
        // Callback yang sama dikirim ulang.
        $this->postJson('/webhooks/vipayment', $payload, ['X-Client-Signature' => $this->signature()])->assertOk();

        $this->assertSame(1, CustomerFulfillmentResult::count());
        $this->assertSame(self::PLN_TOKEN, $this->stored($t)->result_payload['token']);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    // ---- 3. polling / rekonsiliasi ----------------------------------------------------

    public function test_polling_success_writes_the_result(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', self::PLN_NOTE);
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->fresh()->status);
        $this->assertSame('ready', $this->stored($t)->state);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    // ---- 4. processing dan failed --------------------------------------------------------

    public function test_processing_has_no_result_and_reports_processing(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'processing');
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $this->assertNull($this->stored($t));

        $api = $this->api($t);
        $this->assertSame('processing', $api['status']);
        $this->assertSame('TOKEN', $api['type'], 'tipe yang diharapkan sudah diketahui sebelum selesai');
        $this->assertNull($api['result']);
        Mail::assertNothingSent();
    }

    public function test_failed_fulfillment_has_no_result_and_a_customer_safe_message(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'error', 'Saldo reseller habis, hubungi CS provider kode INTERNAL-42');
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $this->assertNull($this->stored($t));

        $api = $this->api($t);
        $this->assertSame('failed', $api['status']);
        $this->assertStringNotContainsString('INTERNAL-42', json_encode($api));
        $this->assertStringNotContainsString('Saldo reseller', json_encode($api));

        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) {
            $html = $mail->render();

            return str_contains($html, 'GAGAL') && !str_contains($html, 'INTERNAL-42') && !str_contains($html, 'Saldo reseller');
        });
    }

    // ---- 5. STATUS_ONLY: note provider tidak tampil -------------------------------------

    public function test_status_only_success_never_exposes_the_provider_note(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Success 2026-09-25 21:00:26 INTERNAL-REF-777');
        $t = $this->openOrderFor(20, 'ML5_0-S1A', ['zone' => '2685', 'target' => '1234567890']);

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $row = $this->stored($t);
        $this->assertSame('STATUS_ONLY', $row->result_type);
        $this->assertSame('none', $row->state);
        $this->assertNull($row->result_payload);

        $api = $this->api($t);
        $this->assertSame('success', $api['status']);
        $this->assertSame('STATUS_ONLY', $api['type']);
        $this->assertNull($api['result']);
        $this->assertStringNotContainsString('INTERNAL-REF-777', json_encode($api));

        $view = app(CustomerFulfillmentPresenter::class)->present($t->fresh(), true);
        $this->assertSame('****7890 (2685)', $view['summary']['target'], 'target dimasker');
        $this->assertStringNotContainsString('INTERNAL-REF-777', json_encode($view));

        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) {
            return !str_contains($mail->render(), 'INTERNAL-REF-777');
        });
    }

    public function test_provider_reference_notes_on_prepaid_status_only_products_are_not_shown(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'API4464720260917183132AOH');
        $t = $this->openOrderFor(50, 'TDU13', ['kind' => 'prepaid', 'target' => '081234567890']);

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $this->assertSame('STATUS_ONLY', $this->stored($t)->result_type);
        $this->assertStringNotContainsString('API4464720260917183132AOH', json_encode($this->api($t)));
        Mail::assertSent(OrderStatusUpdatedMail::class, fn ($m) => !str_contains($m->render(), 'API4464720260917183132AOH'));
    }

    // ---- 6. default-deny: delivery yang tidak dikenali ------------------------------------

    public function test_unrecognised_code_note_is_never_shown_and_alerts_the_admin(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Sukses Terkirim - kode rahasia MARKER-XYZ-999 dari provider');
        $t = $this->openOrderFor(30, 'STEAM60-S1');

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $row = $this->stored($t);
        $this->assertSame('CODE', $row->result_type);
        $this->assertSame('unparsed', $row->state);
        $this->assertNull($row->result_payload);

        $api = $this->api($t);
        $this->assertSame('success', $api['status']);
        $this->assertFalse($api['available']);
        $this->assertNull($api['result']);
        $this->assertStringNotContainsString('MARKER-XYZ-999', json_encode($api));

        // Pelanggan diberi tahu aman; admin diperingatkan tanpa isi note.
        $this->assertSame(OrderAttention::RESULT_UNRECOGNIZED, $t->fresh()->attention_reason);
        Mail::assertSent(OpsAlertMail::class);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) {
            $html = $mail->render();

            return !str_contains($html, 'MARKER-XYZ-999') && str_contains($html, 'sedang disiapkan');
        });
    }

    public function test_recognised_code_is_stored_encrypted_and_shown(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Kode: ABCD-1234-EFGH');
        $t = $this->openOrderFor(30, 'STEAM60-S1');

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $this->assertSame('ready', $this->stored($t)->state);

        $raw = (string) DB::table('customer_fulfillment_results')->value('result_payload');
        $this->assertStringNotContainsString('ABCD-1234-EFGH', $raw, 'payload harus terenkripsi di database');

        $api = $this->api($t);
        $this->assertSame('ABCD-1234-EFGH', $api['result']['value']);
    }

    public function test_access_and_link_results_are_extracted_from_production_shaped_notes(): void
    {
        $this->makeService(60, 31, 'CANVADESAINER1BLN-S1', 'game', [], 'Canva Desainer');

        $this->fakeProviderWithNotes('waiting', null, 'success', 'AKUN=pemilik@mail.com | PASSWORD=Rahasia123 | KETENTUAN=https://example.com/aturan');
        $capcut = $this->openOrderFor(40, 'CAPCUTPRIVATE7D-S1');
        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $access = $this->api($capcut);
        $this->assertSame('ACCESS', $access['type']);
        $labels = array_column($access['result']['items'], 'value', 'label');
        $this->assertSame('pemilik@mail.com', $labels['Akun']);
        $this->assertSame('Rahasia123', $labels['Kata sandi']);

        $this->fakeProviderWithNotes('waiting', null, 'success', 'Tim Contoh - Silakan Join Canva Team. Link Team: https://www.canva.com/brand/join?token=abc');
        $canva = $this->openOrderFor(60, 'CANVADESAINER1BLN-S1');
        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $link = $this->api($canva);
        $this->assertSame('LINK', $link['type']);
        $this->assertSame('https://www.canva.com/brand/join?token=abc', $link['result']['link']['url']);
    }

    // ---- ASSISTED: pesanan berhasil, pelanggan masih punya langkah berikutnya --------------------------

    public function test_assisted_success_shows_next_steps_and_never_the_provider_note(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Hubungi admin, kode OTP internal OTP-RAHASIA-1');
        $t = $this->openOrderFor(70, 'DISNEY1BLN-S1');

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $row = $this->stored($t);
        $this->assertSame('ASSISTED', $row->result_type);
        $this->assertSame('ready', $row->state);
        $this->assertSame([], $row->result_payload, 'tanpa extract: isi note tidak dibawa');

        $view = app(CustomerFulfillmentPresenter::class)->present($t->fresh(), true);
        $this->assertSame('success', $view['status']);
        $this->assertSame('ASSISTED', $view['type']);
        $this->assertSame('Pesanan berhasil', $view['title']);
        $this->assertStringContainsString('Ikuti langkah berikutnya', $view['message']);
        $this->assertNotEmpty($view['steps']);
        $this->assertStringNotContainsString('OTP-RAHASIA-1', json_encode($view));
    }

    public function test_netflix_sharing_extracts_only_the_username_and_login_link(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'akunnetflix01 | Link Login Chat Admin | CARA LOGIN= https://www.netflix.com/login-link/abc');
        $t = $this->openOrderFor(80, 'NTFLXSHARE30DGAR28D-S2');

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $this->assertSame(['login_url' => 'https://www.netflix.com/login-link/abc', 'username' => 'akunnetflix01'], $this->stored($t)->result_payload);

        $view = app(CustomerFulfillmentPresenter::class)->present($t->fresh(), true);
        $this->assertSame('https://www.netflix.com/login-link/abc', $view['link']['url']);
        $this->assertSame('akunnetflix01', $view['items'][0]['value']);
        $this->assertStringNotContainsString('Chat Admin', json_encode($view));

        // Pemanggil yang belum terbukti pemilik tidak melihat username/link.
        $locked = app(CustomerFulfillmentPresenter::class)->present($t->fresh(), false);
        $this->assertNull($locked['link']);
        $this->assertSame([], $locked['items']);
    }

    // ---- 7. sumber note: payload final, BUKAN note lama (BUG-05) ------------------------------

    public function test_stale_internal_note_never_becomes_the_customer_result(): void
    {
        // Note lama valid-seperti-token (mis. sisa pesan) + payload final tanpa note.
        $this->fakeProviderWithNotes('waiting', null, 'success', null);
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid', 'note' => self::PLN_NOTE]);

        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $row = $this->stored($t);
        $this->assertSame('unparsed', $row->state, 'token dari note LAMA tidak boleh dipakai');
        $this->assertNull($row->result_payload);
        $this->assertStringNotContainsString(self::PLN_TOKEN, json_encode($this->api($t)));
    }

    public function test_internal_balance_message_left_in_note_does_not_leak_into_the_success_email(): void
    {
        $this->fakeProviderWithNotes('success', null);
        $t = $this->orderFor(50, 'TDU13', 'Telkomsel Data 1 GB', [
            'kind' => 'prepaid',
            'note' => 'VIP Reseller menolak permintaan pemesanan prepaid: Saldo Anda tidak cukup untuk melakukan pemesanan ini [1].',
        ]);

        app(OrderService::class)->fulfill($t);

        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) {
            $html = $mail->render();

            return !str_contains($html, 'Saldo Anda') && !str_contains($html, 'menolak permintaan');
        });
    }

    // ---- 8. idempoten ------------------------------------------------------------------------------

    public function test_the_result_is_written_once_and_never_overwritten(): void
    {
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);

        $first  = app(FulfillmentOutcome::class)->recordSuccess($t, self::PLN_NOTE);
        $second = app(FulfillmentOutcome::class)->recordSuccess($t, '4321-8765-2109-6543-0987');

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, CustomerFulfillmentResult::count());
        $this->assertSame(self::PLN_TOKEN, $this->stored($t)->result_payload['token']);
    }

    public function test_final_status_is_not_reopened_by_a_late_callback_with_another_note(): void
    {
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);
        app(TransactionUpdater::class)->apply($t, ['status' => 'success', 'note' => self::PLN_NOTE]);
        app(TransactionUpdater::class)->apply($t->fresh(), ['status' => 'success', 'note' => '5555-6666-7777-8888-9999']);

        $this->assertSame(self::PLN_TOKEN, $this->stored($t)->result_payload['token']);
    }

    public function test_a_failure_writing_the_result_never_breaks_the_status_update(): void
    {
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);
        DB::statement('DROP TABLE customer_fulfillment_results');

        app(TransactionUpdater::class)->apply($t, ['status' => 'success', 'note' => self::PLN_NOTE]);

        $this->assertSame(VipTransaction::STATUS_SUCCESS, $t->fresh()->status);
        // Tanpa baris hasil pelanggan hanya melihat status aman, bukan note.
        $view = app(CustomerFulfillmentPresenter::class)->present($t->fresh(), true);
        $this->assertFalse($view['available']);
        $this->assertStringNotContainsString(self::PLN_TOKEN, json_encode($view));
    }
}
