<?php

namespace Tests\Feature\Fulfillment;

use App\Mail\OrderFulfilledMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\OrderAccess;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Tests\Concerns\BuildsFulfillmentFixtures;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Kartu hasil di halaman pembayaran dan blok hasil di email dirender dari
 * presenter yang sama; keduanya meng-escape semua nilai dan tidak pernah
 * memakai note mentah provider.
 */
class FulfillmentRenderingTest extends TestCase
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
        $this->makeService(31, 31, 'CANVAANGGOTA1BLN-S1', 'game', [], 'Canva Anggota');
        $this->makeService(32, 32, 'CAPCUTPRIVATE7D-S1', 'game', [], 'CapCut Private');
        $this->makeService(40, 106, 'NTFLXSHARE30DGAR28D-S2', 'game', [], 'Netflix Sharing');
    }

    /** Pesanan sukses dengan baris hasil yang ditulis LANGSUNG (melewati parser). */
    private function finished(int $serviceId, string $type, string $state, ?array $payload, array $overrides = []): VipTransaction
    {
        $t = $this->orderFor($serviceId, 'X', 'Produk Uji', array_merge([
            'status'         => VipTransaction::STATUS_SUCCESS,
            'trx_id'         => 'TRX-' . $serviceId,
            'last_status_at' => now(),
        ], $overrides));

        CustomerFulfillmentResult::create([
            'vip_transaction_id' => $t->getKey(), 'result_type' => $type, 'state' => $state,
            'result_payload' => $payload, 'rule' => 'TEST',
        ]);

        return $t->fresh();
    }

    private function card(VipTransaction $t, bool $authorized = true, ?string $verify = null): string
    {
        $t->load('fulfillmentResult');

        return View::make('store.payment.partials.fulfillment', [
            'transaction'  => $t,
            'fulfillment'  => app(CustomerFulfillmentPresenter::class)->present($t, $authorized),
            'verifyStatus' => $verify,
        ])->render();
    }

    // ---- kartu per tipe --------------------------------------------------------------------

    public function test_token_card_shows_the_big_token_with_a_copy_button(): void
    {
        $t = $this->finished(10, 'TOKEN', 'ready', ['token' => self::PLN_TOKEN, 'digits' => '12345678901234567890', 'name' => 'BUDI CONTOH', 'tariff' => 'R1', 'power' => '900 VA', 'kwh' => '161,5']);

        $html = $this->card($t);

        $this->assertStringContainsString('Token PLN', $html);
        $this->assertStringContainsString(self::PLN_TOKEN, $html);
        $this->assertStringContainsString('Salin Token', $html);
        $this->assertStringContainsString('data-copy="12345678901234567890"', $html);
        $this->assertStringContainsString('BUDI CONTOH', $html);
        $this->assertStringContainsString('R1 / 900 VA', $html);
        $this->assertStringContainsString('meteran', $html);
    }

    public function test_code_card_lists_each_code_with_its_own_copy_button(): void
    {
        $t = $this->finished(30, 'CODE', 'ready', ['items' => [['code' => 'ABCD-1234-EFGH', 'label' => null], ['code' => 'WXYZ-5678-QRST', 'label' => null]]]);

        $html = $this->card($t);

        $this->assertStringContainsString('Kode Voucher', $html);
        $this->assertStringContainsString('ABCD-1234-EFGH', $html);
        $this->assertStringContainsString('WXYZ-5678-QRST', $html);
        $this->assertSame(2, substr_count($html, 'Salin Kode'));
    }

    public function test_link_card_has_copy_and_a_safe_open_button(): void
    {
        $t = $this->finished(31, 'LINK', 'ready', ['url' => 'https://www.canva.com/brand/join?token=abc&x=1', 'host' => 'www.canva.com', 'label' => 'Contoh']);

        $html = $this->card($t);

        $this->assertStringContainsString('Salin Link', $html);
        $this->assertStringContainsString('Buka Link', $html);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $html);
        $this->assertStringContainsString('href="https://www.canva.com/brand/join?token=abc&amp;x=1"', $html);
        $this->assertStringContainsString('Contoh', $html);
    }

    public function test_access_card_masks_the_password_until_toggled(): void
    {
        $t = $this->finished(32, 'ACCESS', 'ready', ['account' => 'pemilik@mail.com', 'password' => 'Rahasia123', 'pin' => null, 'profile' => null, 'login_url' => null, 'notes' => [['label' => 'Ketentuan', 'text' => 'Jangan ubah password', 'url' => null]]]);

        $html = $this->card($t);

        $this->assertStringContainsString('pemilik@mail.com', $html);
        $this->assertStringContainsString('data-role="secret-mask"', $html);
        $this->assertMatchesRegularExpression('/<span data-role="secret-value"[^>]*hidden[^>]*>Rahasia123<\/span>/', $html);
        $this->assertStringContainsString('data-role="secret-toggle"', $html);
        $this->assertStringContainsString('Jangan ubah password', $html);
    }

    public function test_assisted_card_says_the_order_succeeded_and_gives_the_next_step(): void
    {
        $t = $this->finished(40, 'ASSISTED', 'ready', ['username' => 'user123', 'login_url' => 'https://www.netflix.com/login']);

        $html = $this->card($t);

        $this->assertStringContainsString('Pesanan berhasil', $html);
        $this->assertStringContainsString('Ikuti langkah berikutnya', $html);
        $this->assertStringContainsString('user123', $html);
        $this->assertStringContainsString('Buka Link Login', $html);
        $this->assertStringContainsString('WhatsApp', $html);
        $this->assertStringNotContainsString('Chat Admin |', $html);
    }

    public function test_status_only_card_shows_a_masked_summary_and_no_copy_buttons(): void
    {
        $t = $this->finished(20, 'STATUS_ONLY', 'none', null, ['target' => '1234567890', 'zone' => '2685', 'service_name' => 'Mobile Legends — 15 Diamonds', 'note' => 'Success PROVIDER-NOTE-XYZ']);

        $html = $this->card($t);

        $this->assertStringContainsString('Pesanan berhasil', $html);
        $this->assertStringContainsString('Mobile Legends — 15 Diamonds', $html);
        $this->assertStringContainsString('****7890 (2685)', $html);
        $this->assertStringNotContainsString('1234567890', $html);
        $this->assertStringNotContainsString('PROVIDER-NOTE-XYZ', $html);
        $this->assertStringNotContainsString('data-copy', $html);
    }

    public function test_non_owner_gets_a_verification_gate_and_no_secret(): void
    {
        $t = $this->finished(10, 'TOKEN', 'ready', ['token' => self::PLN_TOKEN, 'digits' => '12345678901234567890']);

        $html = $this->card($t, false, 'failed');

        $this->assertStringNotContainsString('1234-5678-9012', $html);
        $this->assertStringContainsString('name="contact"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString(route('storefront.payment.verify', $t->reference), $html);
        $this->assertStringContainsString('Data tidak cocok', $html);
    }

    public function test_unrecognised_delivery_shows_a_safe_message_without_any_note(): void
    {
        $t = $this->finished(30, 'CODE', 'unparsed', null, ['note' => 'RAW-PROVIDER-NOTE-999']);

        $html = $this->card($t);

        $this->assertStringContainsString('sedang disiapkan', $html);
        $this->assertStringNotContainsString('RAW-PROVIDER-NOTE-999', $html);
        $this->assertStringNotContainsString('data-copy', $html);
    }

    public function test_processing_and_failed_states(): void
    {
        $processing = $this->orderFor(10, 'PLN100', 'PLN', ['status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'T1']);
        $html       = $this->card($processing);
        $this->assertStringContainsString('data-status="processing"', $html);
        $this->assertStringContainsString('Pesanan sedang diproses', $html);
        $this->assertStringContainsString('Hasil pesanan sedang disiapkan.', $html);
        $this->assertStringContainsString('data-role="fulfillment-poll-stopped" hidden', $html);
        $this->assertStringNotContainsString('data-copy', $html);

        $failed = $this->orderFor(10, 'PLN100', 'PLN', ['status' => VipTransaction::STATUS_ERROR, 'trx_id' => 'T2', 'note' => 'Saldo reseller habis INTERNAL-1']);
        $html   = $this->card($failed);
        $this->assertStringContainsString('Pesanan belum berhasil diproses', $html);
        $this->assertStringContainsString('wa.me', str_replace('\/', '/', $html));
        $this->assertStringNotContainsString('INTERNAL-1', $html);
        $this->assertStringNotContainsString('Saldo reseller', $html);
    }

    // ---- XSS / injeksi ------------------------------------------------------------------------------

    public function test_hostile_values_are_escaped_in_the_page_and_in_the_email(): void
    {
        $evil    = '<img src=x onerror=alert(1)>"\'<script>alert(2)</script>';
        $payload = ['account' => $evil, 'password' => $evil, 'pin' => null, 'profile' => $evil, 'login_url' => null,
                    'notes' => [['label' => 'Ketentuan', 'text' => $evil, 'url' => null]]];

        $t = $this->finished(32, 'ACCESS', 'ready', $payload);

        $page = $this->card($t);
        $this->assertStringNotContainsString('<script>alert(2)</script>', $page);
        $this->assertStringNotContainsString('<img src=x', $page);
        $this->assertStringContainsString('&lt;img src=x', $page);

        $html = (new OrderStatusUpdatedMail($t))->render();
        $this->assertStringNotContainsString('<script>alert(2)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_javascript_urls_in_a_stored_payload_never_become_a_clickable_href_from_the_parser_path(): void
    {
        // Jalur sungguhan: note -> parser -> presenter. javascript:/http: ditolak sebelum tersimpan.
        $this->fakeProviderWithNotes('waiting', null, 'success', 'Join: javascript:alert(1) atau http://evil.example.com/x');
        $t = $this->openOrderFor(31, 'CANVAANGGOTA1BLN-S1');

        app(\App\Services\Vipayment\Reconciler::class)->pollOpenTransactions(200, 0);

        $row = CustomerFulfillmentResult::where('vip_transaction_id', $t->getKey())->first();
        $this->assertSame('unparsed', $row->state);
        $this->assertStringNotContainsString('javascript', $this->card($t->fresh()));
    }

    // ---- email --------------------------------------------------------------------------------------

    public function test_a_tampered_or_empty_stored_payload_is_never_rendered_as_a_card(): void
    {
        // Defense in depth: URL divalidasi ulang oleh presenter walau parser sudah memeriksanya.
        $link = $this->finished(31, 'LINK', 'ready', ['url' => 'javascript:alert(1)', 'host' => 'x', 'label' => null]);
        $html = $this->card($link);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('Buka Link', $html);
        $this->assertStringContainsString('sedang disiapkan', $html);

        $access = $this->finished(32, 'ACCESS', 'ready', ['account' => 'a@b.co', 'password' => null, 'pin' => null, 'profile' => null,
            'login_url' => 'javascript:alert(2)', 'notes' => [['label' => 'Ketentuan', 'text' => null, 'url' => 'data:text/html,<b>x']]]);
        $html = $this->card($access);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('data:text', $html);
        $this->assertStringContainsString('a@b.co', $html);

        $empty = $this->finished(10, 'TOKEN', 'ready', []);
        $this->assertStringNotContainsString('Salin Token', $this->card($empty));
    }

    public function test_legacy_delivery_order_without_a_result_row_points_to_the_confirmation_email(): void
    {
        $t = $this->orderFor(10, 'PLN100', 'PLN 100.000', ['status' => VipTransaction::STATUS_SUCCESS, 'trx_id' => 'OLD-1', 'note' => self::PLN_NOTE]);

        $html = $this->card($t);

        $this->assertStringContainsString('email konfirmasi', $html);
        $this->assertStringNotContainsString(self::PLN_TOKEN, $html, 'note lama tidak boleh dipakai sebagai hasil');
        $this->assertStringNotContainsString('data-copy', $html);
    }

    public function test_success_email_carries_the_result_and_a_signed_view_link(): void
    {
        $t = $this->finished(10, 'TOKEN', 'ready', ['token' => self::PLN_TOKEN, 'digits' => '12345678901234567890', 'name' => 'BUDI CONTOH']);

        $html = (new OrderStatusUpdatedMail($t))->render();

        $this->assertStringContainsString(self::PLN_TOKEN, $html);
        $this->assertStringContainsString('Lihat Hasil Pesanan', $html);
        $this->assertStringContainsString('/pesanan/' . $t->reference . '/akses', $html);
        $this->assertStringContainsString('signature=', $html);
        // Kalimat lama yang keliru tentang salinan tidak boleh muncul lagi.
        $this->assertStringNotContainsString('tidak menyimpan salinan', $html);
    }

    public function test_email_can_leave_secrets_out_and_only_link_to_the_result(): void
    {
        config(['fulfillment_results.email_include_secrets' => false]);
        $t = $this->finished(32, 'ACCESS', 'ready', ['account' => 'pemilik@mail.com', 'password' => 'Rahasia123', 'pin' => null, 'profile' => null, 'login_url' => null, 'notes' => []]);

        $html = (new OrderStatusUpdatedMail($t))->render();

        $this->assertStringNotContainsString('Rahasia123', $html);
        $this->assertStringNotContainsString('pemilik@mail.com', $html);
        $this->assertStringContainsString('Lihat Hasil Pesanan', $html);
    }

    public function test_status_only_email_has_no_result_button_and_no_provider_note(): void
    {
        $t = $this->finished(20, 'STATUS_ONLY', 'none', null, ['note' => 'Success PROVIDER-NOTE-XYZ']);

        $html = (new OrderStatusUpdatedMail($t))->render();

        $this->assertStringContainsString('BERHASIL', $html);
        $this->assertStringNotContainsString('Lihat Hasil Pesanan', $html);
        $this->assertStringNotContainsString('PROVIDER-NOTE-XYZ', $html);
        $this->assertStringNotContainsString('Catatan pesanan', $html);
    }

    public function test_assisted_and_unrecognised_emails_never_print_the_note(): void
    {
        $assisted = $this->finished(40, 'ASSISTED', 'ready', ['username' => 'user123'], ['note' => 'RAW-ASSISTED-NOTE']);
        $html     = (new OrderStatusUpdatedMail($assisted))->render();
        $this->assertStringContainsString('Langkah berikutnya', $html);
        $this->assertStringContainsString('user123', $html);
        $this->assertStringNotContainsString('RAW-ASSISTED-NOTE', $html);

        $unparsed = $this->finished(30, 'CODE', 'unparsed', null, ['note' => 'RAW-CODE-NOTE-42']);
        $html     = (new OrderStatusUpdatedMail($unparsed))->render();
        $this->assertStringContainsString('sedang disiapkan', $html);
        $this->assertStringNotContainsString('RAW-CODE-NOTE-42', $html);
    }

    public function test_processing_email_never_includes_the_note(): void
    {
        $t = $this->orderFor(10, 'PLN100', 'PLN', ['status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'T3', 'note' => 'PENDING-NOTE-INTERNAL']);

        $html = (new OrderFulfilledMail($t))->render();

        $this->assertStringNotContainsString('PENDING-NOTE-INTERNAL', $html);
    }

    // ---- model & penjaga statis ------------------------------------------------------------------------

    public function test_the_payload_is_hidden_from_model_serialisation(): void
    {
        $t   = $this->finished(10, 'TOKEN', 'ready', ['token' => self::PLN_TOKEN, 'digits' => '12345678901234567890']);
        $row = CustomerFulfillmentResult::first();

        $this->assertArrayNotHasKey('result_payload', $row->toArray());
        $this->assertStringNotContainsString('1234-5678-9012', $row->toJson());
        $this->assertSame(self::PLN_TOKEN, $row->result_payload['token'], 'tetap terbaca lewat atribut untuk kode yang berhak');
    }

    public function test_customer_facing_code_never_reads_the_raw_provider_note(): void
    {
        $files = [
            'app/Services/Fulfillment/CustomerFulfillmentPresenter.php',
            'app/Services/Fulfillment/OrderAccess.php',
            'app/Http/Controllers/Api/TransactionController.php',
            'app/Mail/OrderStatusUpdatedMail.php',
            'resources/views/emails/order-status-updated.blade.php',
            'resources/views/emails/partials/fulfillment-result.blade.php',
            'resources/views/store/payment/partials/fulfillment.blade.php',
            'resources/views/store/payment/partials/fulfillment-items.blade.php',
            'resources/views/store/invoices/index.blade.php',
        ];

        foreach ($files as $file) {
            $source = file_get_contents(base_path($file));

            $this->assertDoesNotMatchRegularExpression('/->note\b|\[\'note\'\]|\["note"\]/', $source, "{$file} membaca note mentah");
        }
    }
}
