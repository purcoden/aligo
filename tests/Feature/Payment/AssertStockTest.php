<?php

namespace Tests\Feature\Payment;

use App\Http\Controllers\Api\CheckoutController;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Vipayment\OrderService;
use App\Support\SafeMessage;
use Illuminate\Support\Facades\Http;
use ReflectionClassConstant;
use RuntimeException;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\Concerns\BuildsStockFixtures;
use Tests\TestCase;

/**
 * Cek stok langsung ke provider saat draft() — sebelum pembayaran.
 */
class AssertStockTest extends TestCase
{
    use BuildsPaymentFixtures;
    use BuildsStockFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();
        $this->addStockSchema();
        VipService::query()->delete(); // buang layanan seed milik fixture pembayaran
    }

    /** @return array<string, mixed> */
    private function input(int $quantity = 1): array
    {
        return ['target' => '12345678', 'zone' => '1234', 'quantity' => $quantity];
    }

    private function draft(VipService $service, int $quantity = 1): VipTransaction
    {
        return app(OrderService::class)->draft($service, $this->input($quantity));
    }

    private function trackedService(string $code, array $attributes = []): VipService
    {
        return $this->stockService($code, $attributes + ['stock_supported' => true, 'stock' => 50]);
    }

    public function test_sold_out_at_provider_blocks_draft_with_generic_message(): void
    {
        $service = $this->trackedService('ACC-SOLD');
        $this->fakeStock(['ACC-SOLD' => ['stock' => 0]]);

        try {
            $this->draft($service);
            $this->fail('Seharusnya ditolak karena stok habis.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('ACC-SOLD', $e->getMessage());
            $this->assertSame(SafeMessage::UNAVAILABLE, SafeMessage::forCustomer($e, 'fallback'));
        }

        $this->assertSame(0, VipTransaction::count());

        // Angka segar disimpan: layanan langsung tampil habis di storefront.
        $service->refresh();
        $this->assertSame(0, $service->stock);
        $this->assertSame('empty', $service->status);
    }

    public function test_insufficient_stock_blocks_draft_without_leaking_code_or_numbers(): void
    {
        $service = $this->trackedService('ACC-LOW', ['meta' => ['joki' => true]]);
        $this->fakeStock(['ACC-LOW' => ['stock' => 3]]);

        try {
            $this->draft($service, 5);
            $this->fail('Seharusnya ditolak karena stok tidak cukup.');
        } catch (RuntimeException $e) {
            $message = SafeMessage::forCustomer($e, 'fallback');

            // Pesan aplikasi lolos apa adanya (bukan jatuh ke fallback) ...
            $this->assertNotSame('fallback', $message);
            // ... tanpa kode layanan dan tanpa angka stok/permintaan.
            $this->assertStringNotContainsString('ACC-LOW', $message);
            $this->assertDoesNotMatchRegularExpression('/\d/', $message);
        }

        $this->assertSame(0, VipTransaction::count());
        $this->assertSame(3, $service->fresh()->stock);
    }

    public function test_sufficient_stock_creates_the_draft_and_refreshes_the_stored_number(): void
    {
        $service = $this->trackedService('ACC-OK');
        $this->fakeStock(['ACC-OK' => ['stock' => 12]]);

        $transaction = $this->draft($service);

        $this->assertSame(1, VipTransaction::count());
        $this->assertSame('ACC-OK', $transaction->service_code);
        $this->assertSame(['ACC-OK'], $this->stockRequests);
        $this->assertSame(12, $service->fresh()->stock);
        $this->assertSame('available', $service->fresh()->status);
    }

    public function test_provider_outage_fails_open(): void
    {
        $service = $this->trackedService('ACC-DOWN');
        $this->fakeStock(['ACC-DOWN' => 'down']);

        $this->draft($service);

        $this->assertSame(1, VipTransaction::count());
        $this->assertSame(50, $service->fresh()->stock);
    }

    public function test_provider_rejection_means_untracked_so_order_proceeds_and_flag_is_cleared(): void
    {
        $service = $this->trackedService('ACC-NOSTOCK');
        $this->fakeStock(['ACC-NOSTOCK' => 'reject']);

        $this->draft($service);

        $this->assertSame(1, VipTransaction::count());

        $service->refresh();
        $this->assertFalse($service->stock_supported);
        $this->assertNull($service->stock);
    }

    public function test_untracked_and_non_game_services_never_call_the_provider(): void
    {
        $this->fakeStock();

        $this->draft($this->stockService('UNKNOWN'));
        $this->draft($this->stockService('UNSUP', ['stock_supported' => false]));
        $this->draft($this->stockService('SOSMED', ['kind' => VipService::KIND_SOCIAL, 'stock_supported' => true, 'stock' => 9]), 1000);

        $this->assertSame([], $this->stockRequests);
        Http::assertNothingSent();
        $this->assertSame(3, VipTransaction::count());
    }

    public function test_stock_check_fits_inside_the_duplicate_click_lock_together_with_tripay(): void
    {
        $lock = (new ReflectionClassConstant(CheckoutController::class, 'DUPLICATE_LOCK_SECONDS'))->getValue();

        $this->assertLessThan(
            $lock,
            OrderService::STOCK_CHECK_TIMEOUT + (int) config('tripay.timeout'),
            'Cek stok + Tripay harus selesai sebelum lock anti-klik-ganda kedaluwarsa.'
        );
    }
}
