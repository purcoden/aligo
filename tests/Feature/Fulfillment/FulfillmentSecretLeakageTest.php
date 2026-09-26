<?php

namespace Tests\Feature\Fulfillment;

use App\Mail\OrderStatusUpdatedMail;
use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\TransactionUpdater;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Monolog\Handler\TestHandler;
use Tests\Concerns\BuildsFulfillmentFixtures;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Nilai hasil (token/kode/kata sandi) dan data internal provider (saldo, kode
 * layanan, trx_id, harga modal) tidak boleh bocor ke log maupun ke muatan
 * yang dilihat pelanggan.
 */
class FulfillmentSecretLeakageTest extends TestCase
{
    use BuildsPaymentFixtures;
    use BuildsFulfillmentFixtures;

    private TestHandler $logs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        $this->logs = new TestHandler();
        Log::channel()->getLogger()->pushHandler($this->logs);

        $this->makeService(10, 182, 'PLN100', 'prepaid', ['type' => 'token-pln'], 'PLN 100.000');
        $this->makeService(30, 99, 'STEAM60-S1', 'game', [], 'IDR 60.000 STEAM');
        $this->makeService(32, 32, 'CAPCUTPRIVATE7D-S1', 'game', [], 'CapCut Private');
    }

    private function everythingLogged(): string
    {
        return implode("\n", array_map(
            fn ($record) => $record->message . ' ' . json_encode($record->context) . ' ' . json_encode($record->extra),
            $this->logs->getRecords()
        ));
    }

    public function test_result_values_never_reach_the_logs_on_success_unparsed_or_failure(): void
    {
        // 1. ACCESS sukses (kata sandi harus tetap di luar log).
        $this->fakeProviderWithNotes('waiting', null, 'success', 'AKUN=pemilik@mail.com | PASSWORD=PASSWORDMARKER987 | KETENTUAN=https://example.com/aturan');
        $this->openOrderFor(32, 'CAPCUTPRIVATE7D-S1');
        app(Reconciler::class)->pollOpenTransactions(200, 0);

        // 2. CODE tidak dikenali (isi note asing tidak boleh dicatat).
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Sukses kode rahasia UNPARSEDMARKER-555');
        $this->openOrderFor(30, 'STEAM60-S1');
        app(Reconciler::class)->pollOpenTransactions(200, 0);

        // 3. Token valid tetapi penulisan hasil gagal (tabel hilang) -> pesan error tanpa nilai.
        $this->fakeProviderWithNotes('waiting', null, 'success', self::PLN_NOTE);
        $t = $this->openOrderFor(10, 'PLN100', ['kind' => 'prepaid']);
        DB::statement('DROP TABLE customer_fulfillment_results');
        app(TransactionUpdater::class)->apply($t, ['status' => 'success', 'note' => self::PLN_NOTE]);

        $logged = $this->everythingLogged();

        foreach (['PASSWORDMARKER987', 'pemilik@mail.com', 'UNPARSEDMARKER-555', '1234-5678-9012', '12345678901234567890', 'BUDI CONTOH'] as $secret) {
            $this->assertStringNotContainsString($secret, $logged, "log memuat nilai hasil: {$secret}");
        }

        $this->assertNotSame('', $logged, 'sanity: tes ini memang menangkap log (parser gagal & simpan gagal dicatat)');
    }

    public function test_internal_provider_data_never_reaches_customer_payloads(): void
    {
        $this->fakeProviderWithNotes('success', self::PLN_NOTE);
        $t = $this->orderFor(10, 'PLN100', 'PLN 100.000', ['kind' => 'prepaid']);

        app(OrderService::class)->fulfill($t);
        $t->refresh();

        // Sanity: data internal memang tersimpan untuk admin.
        $this->assertSame('TRX-ORDER-1', $t->trx_id);
        $this->assertSame(987654, $t->meta['provider_balance']);
        $this->assertSame('INTERNAL-SERVICE-CODE', $t->meta['provider_service']);

        $presenter = app(CustomerFulfillmentPresenter::class);
        $payloads  = [
            json_encode($presenter->present($t, true)),
            json_encode($presenter->forApi($t, true)),
            json_encode($presenter->forApi($t, false)),
            $this->getJson(route('storefront.payment.status', $t->reference))->getContent(),
            $this->withSession(['fulfillment.granted' => [$t->reference => time()]])
                ->getJson(route('storefront.payment.status', $t->reference))->getContent(),
            $this->withSession(['fulfillment.granted' => [$t->reference => time()]])
                ->get(route('storefront.payment.show', $t->reference))->getContent(),
            (new OrderStatusUpdatedMail($t))->render(),
        ];

        foreach ($payloads as $i => $body) {
            foreach (['TRX-ORDER-1', '987654', 'INTERNAL-SERVICE-CODE', 'provider_balance', 'provider_service', 'cost_price', 'provider_dispatch'] as $internal) {
                $this->assertStringNotContainsString($internal, $body, "payload #{$i} memuat data internal: {$internal}");
            }
        }
    }

    public function test_the_stored_payload_is_encrypted_and_cannot_be_read_from_the_raw_column(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'AKUN=pemilik@mail.com | PASSWORD=PASSWORDMARKER987');
        $this->openOrderFor(32, 'CAPCUTPRIVATE7D-S1');
        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $raw = (string) DB::table('customer_fulfillment_results')->value('result_payload');

        $this->assertNotSame('', $raw);
        $this->assertStringNotContainsString('PASSWORDMARKER987', $raw);
        $this->assertStringNotContainsString('pemilik@mail.com', $raw);
        $this->assertSame('PASSWORDMARKER987', CustomerFulfillmentResult::first()->result_payload['password']);
    }

    public function test_unrecognised_result_is_reported_to_admin_without_the_note_content(): void
    {
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Sukses kode rahasia ADMINMAILMARKER-777');
        $this->openOrderFor(30, 'STEAM60-S1');
        app(Reconciler::class)->pollOpenTransactions(200, 0);

        $sent = Mail::sent(\App\Mail\OpsAlertMail::class);
        $this->assertCount(1, $sent);

        foreach ($sent as $mail) {
            $this->assertStringNotContainsString('ADMINMAILMARKER-777', $mail->render());
        }

        $this->assertStringNotContainsString('ADMINMAILMARKER-777', $this->everythingLogged());
    }
}
