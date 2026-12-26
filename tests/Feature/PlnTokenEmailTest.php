<?php

namespace Tests\Feature;

use App\Mail\CustomerEmailOtpMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Vipayment\TransactionUpdater;
use App\Support\PlnTokenExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PlnTokenEmailTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlnPrepaidTransaction(array $overrides = []): VipTransaction
    {
        $category = ServiceCategory::create([
            'name' => 'PLN',
            'label' => 'Token Listrik PLN',
            'slug' => 'pln',
            'kind' => VipService::KIND_PREPAID,
            'is_active' => true,
        ]);

        $service = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $category->id,
            'category' => 'PLN',
            'code' => 'pln20',
            'name' => 'Token PLN 20.000',
            'kind' => VipService::KIND_PREPAID,
            'price_basic' => 20000,
            'sell_price' => 20500,
            'status' => 'available',
            'is_active' => true,
        ]);

        return VipTransaction::create(array_merge([
            'reference' => 'ALG-PLN-' . uniqid(),
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_PREPAID,
            'vip_service_id' => $service->id,
            'service_code' => 'pln20',
            'service_name' => 'Token PLN 20.000',
            'target' => '530000000001',
            'quantity' => 1,
            'cost_price' => 20000,
            'sell_price' => 20500,
            'payment_amount' => 20500,
            'status' => VipTransaction::STATUS_PENDING,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at' => now(),
            'customer_name' => 'Budi Santoso',
            'customer_email' => 'guest-buyer@example.com',
            'customer_phone' => '081234567890',
            'meta' => [
                'pln_customer_name' => 'BUDI SANTOSO',
                'pln_segment_power' => 'R1 / 1300VA',
            ],
        ], $overrides));
    }

    public function test_extractor_parses_20_digit_token_from_sn_with_extra_info_without_corrupting_sn(): void
    {
        $sn = '1234-5678-9012-3456-7890/BUDI SANTOSO/R1/1300VA/14.5 kWh';
        $res = PlnTokenExtractor::extract($sn);

        $this->assertNotNull($res);
        $this->assertSame('12345678901234567890', $res['digits']);
        $this->assertSame('1234-5678-9012-3456-7890', $res['formatted']);

        $snCompact = '98765432109876543210/SITI/R1M/900VA';
        $res2 = PlnTokenExtractor::extract($snCompact);
        $this->assertSame('9876-5432-1098-7654-3210', $res2['formatted']);

        $this->assertNull(PlnTokenExtractor::extract(''));
        $this->assertNull(PlnTokenExtractor::extract('REF-12345-INVALID'));
    }

    public function test_success_digiflazz_sends_pln_token_email_once_and_preserves_original_sn(): void
    {
        Mail::fake();
        $tx = $this->seedPlnPrepaidTransaction();
        $sn = '1234-5678-9012-3456-7890/BUDI SANTOSO/R1/1300VA/14.5 kWh';

        $updater = app(TransactionUpdater::class);
        $updated = $updater->apply($tx, [
            'status' => 'success',
            'trxid' => 'DF-1001',
            'note' => $sn,
            'price' => 20000,
        ]);

        // SN asli tetap utuh di kolom note
        $this->assertSame($sn, $updated->note);

        // Email OrderStatusUpdatedMail terkirim tepat 1x ke email pembeli dengan token PLN 20 digit
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) use ($tx) {
            $html = $mail->render();

            return $mail->hasTo('guest-buyer@example.com')
                && str_contains($mail->envelope()->subject, 'Token Listrik PLN')
                && str_contains($html, '1234-5678-9012-3456-7890')
                && str_contains($html, $tx->reference)
                && str_contains($html, '530000000001')
                && str_contains($html, 'BUDI SANTOSO')
                && str_contains($html, 'Token PLN 20.000');
        });
    }

    public function test_pending_does_not_send_email_then_success_sends_once_and_duplicate_callback_is_idempotent(): void
    {
        Mail::fake();
        $tx = $this->seedPlnPrepaidTransaction();
        $updater = app(TransactionUpdater::class);

        // 1. Digiflazz masih pending -> 0 email
        $tx = $updater->apply($tx, [
            'status' => 'processing',
            'trxid' => 'DF-2001',
            'note' => 'Sedang diproses',
        ]);
        Mail::assertNothingSent();

        // 2. Callback sukses tiba -> 1 email OrderStatusUpdatedMail
        $sn = '55556666777788889999/BUDI/R1/1300VA';
        $tx = $updater->apply($tx, [
            'status' => 'success',
            'trxid' => 'DF-2001',
            'note' => $sn,
        ]);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);

        // 3. Callback duplikat tiba lagi -> tetap tepat 1 email (idempotent)
        $updater->apply($tx, [
            'status' => 'success',
            'trxid' => 'DF-2001',
            'note' => $sn,
        ]);
        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    public function test_success_with_empty_or_invalid_sn_does_not_send_email_and_flags_anomaly(): void
    {
        Mail::fake();
        $tx = $this->seedPlnPrepaidTransaction();
        $updater = app(TransactionUpdater::class);

        $updated = $updater->apply($tx, [
            'status' => 'success',
            'trxid' => 'DF-3001',
            'note' => 'SUKSES TANPA TOKEN',
        ]);

        Mail::assertNotSent(OrderStatusUpdatedMail::class);
        $this->assertNotEmpty(data_get($updated->refresh()->meta, 'attention'));
    }

    public function test_pln_postpaid_is_not_treated_as_pln_prepaid(): void
    {
        $cat = ServiceCategory::create([
            'name' => 'PLN Pascabayar',
            'label' => 'Tagihan Listrik PLN',
            'slug' => 'pln-pascabayar',
            'kind' => VipService::KIND_PREPAID,
            'is_active' => true,
        ]);
        $svc = VipService::create([
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id,
            'category' => 'PLN Pascabayar',
            'code' => 'post816850',
            'name' => 'Bayar Tagihan Listrik PLN Pascabayar',
            'kind' => VipService::KIND_PREPAID,
            'price_basic' => 152500,
            'sell_price' => 154500,
            'status' => 'available',
            'is_active' => true,
            'meta' => ['billing_type' => 'postpaid'],
        ]);
        $tx = new VipTransaction([
            'service_code' => 'post816850',
            'service_name' => $svc->name,
            'meta' => ['pln_postpaid' => ['ref_id' => 'PLNP-1']],
        ]);
        $tx->setRelation('service', $svc);

        $this->assertFalse(PlnTokenExtractor::isPlnPrepaid($tx));
    }

    public function test_customer_email_otp_uses_unified_aligo_base_layout(): void
    {
        $mail = new CustomerEmailOtpMail('Budi', '654321', 'register', 10);
        $html = $mail->render();

        $this->assertStringContainsString('654321', $html);
        $this->assertStringContainsString('ALIGO', $html);
        $this->assertStringContainsString('Budi', $html);
    }
}
