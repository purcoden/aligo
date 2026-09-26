<?php

namespace Tests\Feature\Fulfillment;

use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use Tests\Concerns\BuildsFulfillmentFixtures;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Semua kalimat yang dirender presenter (halaman pembayaran, API status, email)
 * harus berbahasa Indonesia yang konsisten ("Anda"), singkat, dan bebas istilah
 * internal/provider di setiap status dan tipe hasil.
 */
class CustomerLanguageTest extends TestCase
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
        $this->makeService(40, 106, 'NTFLXSHARE30DGAR28D-S2', 'game', [], 'Netflix Sharing');
    }

    /** @return array<int, VipTransaction> */
    private function everyState(): array
    {
        $out = [];

        foreach ([10, 20, 30, 40] as $serviceId) {
            foreach ([
                ['status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'T'],
                ['status' => VipTransaction::STATUS_PROCESSING, 'trx_id' => 'T'],
                ['status' => VipTransaction::STATUS_ERROR, 'trx_id' => 'T', 'note' => 'Saldo reseller habis INTERNAL'],
                ['status' => VipTransaction::STATUS_CANCELED],
                ['status' => VipTransaction::STATUS_UNPAID, 'payment_status' => VipTransaction::PAY_UNPAID],
                ['status' => VipTransaction::STATUS_SUCCESS, 'trx_id' => 'T', 'last_status_at' => now()],
            ] as $overrides) {
                $out[] = $this->orderFor($serviceId, 'X', 'Produk Uji', $overrides);
            }
        }

        // Sukses dengan hasil tak dikenali, terkunci, dan tanpa baris hasil.
        $unparsed = $this->orderFor(10, 'X', 'Produk Uji', ['status' => VipTransaction::STATUS_SUCCESS, 'trx_id' => 'T']);
        CustomerFulfillmentResult::create(['vip_transaction_id' => $unparsed->getKey(), 'result_type' => 'TOKEN', 'state' => 'unparsed', 'result_payload' => null, 'rule' => 'CAT-182']);
        $out[] = $unparsed;

        return $out;
    }

    public function test_every_customer_sentence_is_indonesian_polite_and_free_of_internal_terms(): void
    {
        $presenter = app(CustomerFulfillmentPresenter::class);
        $seen      = [];

        foreach ($this->everyState() as $transaction) {
            foreach ([true, false] as $authorized) {
                $view = $presenter->present($transaction->fresh(), $authorized);

                $sentences = array_merge([$view['title'], $view['message']], $view['steps']);

                foreach ($sentences as $sentence) {
                    if ($sentence === '' || $sentence === null) {
                        continue;
                    }

                    $seen[$sentence] = true;

                    $this->assertDoesNotMatchRegularExpression('~\bkamu\b|\b(pesanan|pembayaran|akun|email|tujuan)mu\b~i', $sentence, "sapaan tidak konsisten: {$sentence}");
                    $this->assertDoesNotMatchRegularExpression('~provider|vip ?reseller|vipayment|tripay|saldo|trx|service code|kode layanan|INTERNAL|exception|sqlstate|null|undefined~i', $sentence, "istilah internal: {$sentence}");
                    $this->assertDoesNotMatchRegularExpression('~\b(error|failed|success|pending|processing|please|try again|invalid)\b~i', $sentence, "kata Inggris: {$sentence}");
                }
            }
        }

        $this->assertNotEmpty($seen);
    }

    public function test_status_messages_follow_the_agreed_wording(): void
    {
        $presenter = app(CustomerFulfillmentPresenter::class);

        $ok = $presenter->present($this->orderFor(20, 'X', 'Produk Uji', ['status' => VipTransaction::STATUS_SUCCESS, 'trx_id' => 'T', 'last_status_at' => now()])->fresh(), true);
        $this->assertSame('Pesanan berhasil', $ok['title']);

        $processing = $presenter->present($this->orderFor(20, 'X', 'Produk Uji', ['status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'T'])->fresh(), true);
        $this->assertSame('Pesanan sedang diproses', $processing['title']);
        $this->assertSame('Mohon tunggu.', $processing['message']);

        $delivery = $presenter->present($this->orderFor(10, 'X', 'Produk Uji', ['status' => VipTransaction::STATUS_WAITING, 'trx_id' => 'T'])->fresh(), true);
        $this->assertSame('Hasil pesanan sedang disiapkan.', $delivery['message']);

        $failed = $presenter->present($this->orderFor(20, 'X', 'Produk Uji', ['status' => VipTransaction::STATUS_ERROR, 'trx_id' => 'T'])->fresh(), true);
        $this->assertSame('Pesanan belum berhasil diproses', $failed['title']);
        $this->assertStringContainsString('Kami akan menanganinya.', $failed['message']);
    }
}
