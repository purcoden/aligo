<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\TransactionController as CustomerApiTransactionController;
use App\Jobs\SendTransactionalOrderMailJob;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Customer;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\OrderAccess;
use App\Services\Vipayment\TransactionUpdater;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OwnerReplacementEmailAndRedirectTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{customer: Customer, service: VipService, original: VipTransaction, replacement: VipTransaction}
     */
    private function createOrderWithReplacement(
        string $origRef = 'ALG261231174121X7LV9YISSP',
        string $repRef = 'ALG261231202034EJMK5LWLWD',
        string $serviceName = 'Tri Data 30 GB / 30 Hari',
        int $sellPrice = 61600,
        int $paymentFee = 435,
        int $paymentAmount = 62035,
        string $repStatus = VipTransaction::STATUS_PROCESSING,
        ?string $repSn = null,
        bool $linkCompletedMeta = false,
    ): array {
        $cat = ServiceCategory::firstOrCreate(
            ['kind' => 'prepaid', 'name' => 'TRI'],
            ['label' => 'Tri', 'sort_order' => 1, 'is_active' => true]
        );

        $service = VipService::create([
            'kind' => 'prepaid',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'code' => 'pre37097330_' . substr($origRef, -4),
            'category' => 'TRI',
            'name' => $serviceName,
            'price_basic' => 60025,
            'price_premium' => 60025,
            'price_special' => 60025,
            'margin_type' => 'flat',
            'margin_value' => 1575,
            'sell_price' => $sellPrice,
            'status' => 'available',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'name' => 'alvinkvin',
            'username' => 'alvin_' . strtolower(substr($origRef, -6)),
            'email' => 'alvin_' . strtolower(substr($origRef, -6)) . '@example.test',
            'phone' => '089512349778',
            'password' => bcrypt('Secret123!'),
        ]);

        $original = VipTransaction::create([
            'reference' => $origRef,
            'trx_id' => 'FVR-' . $origRef . '-R5',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'provider_ref_id' => 'FVR-' . $origRef . '-R5',
            'kind' => 'prepaid',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $serviceName,
            'target' => '089512349778',
            'quantity' => 1,
            'cost_price' => 60025,
            'sell_price' => $sellPrice,
            'payment_fee' => $paymentFee,
            'payment_amount' => $paymentAmount,
            'payment_group' => VipTransaction::GROUP_QRIS,
            'payment_method' => 'SP',
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_ERROR,
            'refund_status' => VipTransaction::REFUND_NONE,
            'note' => 'RC 70: Timeout Dari Biller',
            'paid_at' => now()->subHours(2),
            'last_status_at' => now()->subHour(),
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'meta' => [
                'mail_sent' => [
                    'order_created' => ['status' => 'sent', 'at' => now()->subHours(2)->toIso8601String()],
                    'payment_paid' => ['status' => 'sent', 'at' => now()->subHours(2)->toIso8601String()],
                    'topup_failed' => ['status' => 'sent', 'at' => now()->subHour()->toIso8601String()],
                ],
            ],
        ]);

        $replacement = VipTransaction::create([
            'reference' => $repRef,
            'trx_id' => 'FVR-' . $repRef,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'provider_ref_id' => 'FVR-' . $repRef,
            'kind' => 'prepaid',
            'vip_service_id' => $service->id,
            'service_code' => $service->code,
            'service_name' => $serviceName,
            'target' => '089512349778',
            'quantity' => 1,
            'cost_price' => 70025,
            'sell_price' => 0,
            'payment_fee' => 0,
            'payment_amount' => 0,
            'payment_status' => VipTransaction::PAY_MANUAL,
            'status' => $repStatus,
            'refund_status' => VipTransaction::REFUND_NONE,
            'provider_sn' => $repSn,
            'note' => $repSn,
            'last_status_at' => $repStatus === VipTransaction::STATUS_SUCCESS ? now() : null,
            'channel' => VipTransaction::CHANNEL_ADMIN,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'meta' => [
                'admin_manual' => true,
                'owner_replacement' => [
                    'replaces_order_id' => $original->id,
                    'replaces_order_reference' => $original->reference,
                    'seller_name' => 'Navarana',
                    'original_customer_sell_idr' => $sellPrice,
                ],
            ],
        ]);

        if ($linkCompletedMeta && $repSn !== null) {
            $meta = (array) $original->meta;
            $meta['replacement_order'] = [
                'id' => $replacement->id,
                'reference' => $replacement->reference,
                'provider_ref_id' => $replacement->provider_ref_id,
                'seller_name' => 'Navarana',
                'status' => VipTransaction::STATUS_SUCCESS,
                'provider_rc' => '00',
                'provider_sn' => $repSn,
                'completed_at' => now()->toIso8601String(),
            ];
            $original->meta = $meta;
            $original->save();
        }

        return compact('customer', 'service', 'original', 'replacement');
    }

    public function test_replacement_success_sends_single_email_using_original_order_identity_amounts_and_replacement_sn(): void
    {
        Mail::fake();

        $fx = $this->createOrderWithReplacement(
            origRef: 'ALG261231174121X7LV9YISSP',
            repRef: 'ALG261231202034EJMK5LWLWD',
            serviceName: 'Tri Data 30 GB / 30 Hari',
            sellPrice: 61600,
            paymentFee: 435,
            paymentAmount: 62035,
            repStatus: VipTransaction::STATUS_PROCESSING,
        );

        $sn = '04382300041344068783';

        // Provider callback menandai replacement sukses -> harus kirim 1 email atas nama order ASLI
        app(TransactionUpdater::class)->apply($fx['replacement'], [
            'status' => 'success',
            'note' => $sn,
            'trxid' => $fx['replacement']->trx_id,
        ]);

        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) use ($fx, $sn): bool {
            $html = $mail->render();

            $this->assertSame($fx['original']->id, $mail->transaction->id);
            $this->assertStringContainsString($fx['original']->reference, $mail->envelope()->subject);
            $this->assertStringNotContainsString($fx['replacement']->reference, $html);
            $this->assertStringContainsString($fx['original']->reference, $html);
            $this->assertStringContainsString('Rp61.600', $html);
            $this->assertStringContainsString('Rp435', $html);
            $this->assertStringContainsString('Rp62.035', $html);
            $this->assertStringContainsString($sn, $html);
            $this->assertStringContainsString('Berhasil', $html);
            $this->assertStringNotContainsString('>Rp0<', $html);

            return true;
        });

        // Idempotensi: kunci mail_sent.topup_success tersimpan di order ASLI, bukan replacement
        $fx['original']->refresh();
        $fx['replacement']->refresh();
        $this->assertSame('sent', data_get($fx['original']->meta, 'mail_sent.topup_success.status'));
        $this->assertNull(data_get($fx['replacement']->meta, 'mail_sent.topup_success'));

        // Panggilan ulang / retry job tidak boleh mengirim email kedua
        app(TransactionUpdater::class)->notifyFinalStatus($fx['replacement']);
        (new SendTransactionalOrderMailJob($fx['replacement']->id, TransactionalMailIdempotency::EVENT_TOPUP_SUCCESS))->handle();
        (new SendTransactionalOrderMailJob($fx['original']->id, TransactionalMailIdempotency::EVENT_TOPUP_SUCCESS))->handle();

        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    public function test_replacement_failure_and_non_success_jobs_never_email_customer(): void
    {
        Mail::fake();

        $fx = $this->createOrderWithReplacement(
            origRef: 'ALG261231193800WRLWBX4EXX',
            repRef: 'ALG261231201349YOZMWN8S8G',
            serviceName: 'Mobile Legends Weekly Diamond Pass (Indonesia)',
            sellPrice: 29200,
            paymentFee: 206,
            paymentAmount: 29406,
            repStatus: VipTransaction::STATUS_PROCESSING,
        );

        // Replacement gagal tidak boleh mengirim email gagal kedua ke pelanggan
        app(TransactionUpdater::class)->apply($fx['replacement'], [
            'status' => 'error',
            'note' => 'RC 02: Gagal lagi',
            'trxid' => $fx['replacement']->trx_id,
        ]);

        // Job order_created / payment_paid / topup_failed untuk replacement wajib diabaikan
        (new SendTransactionalOrderMailJob($fx['replacement']->id, TransactionalMailIdempotency::EVENT_ORDER_CREATED))->handle();
        (new SendTransactionalOrderMailJob($fx['replacement']->id, TransactionalMailIdempotency::EVENT_PAYMENT_PAID))->handle();
        (new SendTransactionalOrderMailJob($fx['replacement']->id, TransactionalMailIdempotency::EVENT_TOPUP_FAILED))->handle();
        (new SendTransactionalOrderMailJob($fx['replacement']->id, TransactionalMailIdempotency::EVENT_TOPUP_SUCCESS))->handle();

        Mail::assertNothingSent();
    }

    public function test_payment_page_invoice_search_and_customer_api_reconcile_replacement_to_original_order(): void
    {
        $sn = '23203542679527 . RefId: LAND2612315VIIBZTMFU';
        $fx = $this->createOrderWithReplacement(
            origRef: 'ALG261231193800WRLWBX4EXX',
            repRef: 'ALG261231201349YOZMWN8S8G',
            serviceName: 'Mobile Legends Weekly Diamond Pass (Indonesia)',
            sellPrice: 29200,
            paymentFee: 206,
            paymentAmount: 29406,
            repStatus: VipTransaction::STATUS_SUCCESS,
            repSn: $sn,
            linkCompletedMeta: true,
        );

        // 1. Presenter & halaman pembayaran order asli menampilkan status BERHASIL + SN replacement
        $presented = app(CustomerFulfillmentPresenter::class)->present($fx['original'], true);
        $this->assertSame(CustomerFulfillmentPresenter::STATUS_SUCCESS, $presented['status']);
        $this->assertSame('Pesanan berhasil', $presented['title']);
        $this->assertSame($sn, $presented['summary']['sn']);

        $this->get(route('storefront.payment.show', $fx['original']->reference))
            ->assertOk()
            ->assertSee('Pesanan berhasil')
            ->assertSee($sn)
            ->assertDontSee('Pesanan belum berhasil diproses');

        // 2. Akses halaman pembayaran, signed access URL, dan cek-transaksi memakai referensi replacement -> redirect ke order asli
        $this->get(route('storefront.payment.show', $fx['replacement']->reference))
            ->assertRedirect(route('storefront.payment.show', $fx['original']->reference));

        $signedRepUrl = app(OrderAccess::class)->signedUrl($fx['replacement']);
        $this->get($signedRepUrl)
            ->assertRedirect(route('storefront.payment.show', $fx['original']->reference));

        $this->get(route('storefront.invoices.search', ['reference' => $fx['replacement']->reference]))
            ->assertRedirect(route('storefront.invoices.search', ['reference' => $fx['original']->reference]));

        // 3. API riwayat pelanggan tidak menampilkan replacement sebagai pembelian kedua
        $apiController = app(CustomerApiTransactionController::class);
        $indexRequest = Request::create('/api/transactions', 'GET');
        $indexRequest->setUserResolver(fn () => $fx['customer']);
        $indexResponse = $apiController->index($indexRequest);
        $indexPayload = $indexResponse->getData(true);

        $this->assertSame(200, $indexResponse->getStatusCode());
        $this->assertCount(1, $indexPayload['data']);
        $this->assertSame($fx['original']->reference, $indexPayload['data'][0]['reference']);
        $this->assertSame(29200, $indexPayload['data'][0]['amount']);
        $this->assertSame('success', $indexPayload['data'][0]['status']);

        // Detail API memakai referensi replacement mengembalikan order asli
        $showRequest = Request::create('/api/transactions/' . $fx['replacement']->reference, 'GET', [
            'contact' => $fx['customer']->email,
        ]);
        $showResponse = $apiController->show($showRequest, $fx['replacement']->reference);
        $showPayload = $showResponse->getData(true)['data'];

        $this->assertSame(200, $showResponse->getStatusCode());
        $this->assertSame($fx['original']->reference, $showPayload['reference']);
        $this->assertSame(29200, $showPayload['amount']);
        $this->assertSame('success', $showPayload['status']);
    }

    public function test_correction_email_renders_exact_breakdown_and_sn_without_showing_replacement_as_second_order(): void
    {
        $sn = '04382300041344068783';
        $fx = $this->createOrderWithReplacement(
            origRef: 'ALG261231174121X7LV9YISSP',
            repRef: 'ALG261231202034EJMK5LWLWD',
            serviceName: 'Tri Data 30 GB / 30 Hari',
            sellPrice: 61600,
            paymentFee: 435,
            paymentAmount: 62035,
            repStatus: VipTransaction::STATUS_SUCCESS,
            repSn: $sn,
            linkCompletedMeta: true,
        );

        $mailable = new OrderStatusUpdatedMail($fx['original'], null, isCorrection: true);
        $html = $mailable->render();

        $this->assertStringContainsString($fx['original']->reference, $mailable->envelope()->subject);
        $this->assertStringContainsString('Pembaruan Detail', $mailable->envelope()->subject);
        $this->assertStringContainsString('Tidak ada transaksi atau tagihan tambahan', $html);
        $this->assertStringContainsString('Harga Produk', $html);
        $this->assertStringContainsString('Rp61.600', $html);
        $this->assertStringContainsString('Biaya Layanan', $html);
        $this->assertStringContainsString('Rp435', $html);
        $this->assertStringContainsString('Total Pembayaran', $html);
        $this->assertStringContainsString('Rp62.035', $html);
        $this->assertStringContainsString($sn, $html);
        $this->assertStringNotContainsString($fx['replacement']->reference, $html);
    }
}
