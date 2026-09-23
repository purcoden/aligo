<?php

namespace Tests\Feature\Payment;

use App\Models\VipTransaction;
use App\Providers\AppServiceProvider;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\IpUtils;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Pengerasan non-provider: proxy tepercaya, APP_DEBUG di produksi, dan
 * pembatasan penggantian bukti transfer.
 */
class HardeningTest extends TestCase
{
    use BuildsPaymentFixtures;

    // Trusted proxy ----------------------------------------------------------------

    public function test_forwarded_for_from_an_untrusted_client_is_ignored(): void
    {
        Route::get('/__ip', fn(Request $r) => response($r->ip()));

        // Klien internet langsung (bukan proxy tepercaya) berpura-pura IP lain.
        $response = $this->call('GET', '/__ip', [], [], [], [
            'REMOTE_ADDR'          => '203.0.113.9',
            'HTTP_X_FORWARDED_FOR' => '1.2.3.4',
        ]);

        $this->assertSame('203.0.113.9', $response->getContent());
    }

    public function test_default_trusted_proxies_are_private_ranges_only_and_wildcard_is_not_used(): void
    {
        $groups = require base_path('config/trustedproxies.php');

        $this->assertTrue(IpUtils::checkIp('127.0.0.1', $groups['private']));
        $this->assertTrue(IpUtils::checkIp('10.1.2.3', $groups['private']));
        $this->assertFalse(IpUtils::checkIp('203.0.113.9', $groups['private']));

        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringNotContainsString("at: '*'", $bootstrap);
        $this->assertStringNotContainsString(': \'*\');', $bootstrap);
    }

    public function test_cloudflare_ranges_are_valid_cidrs_and_match_edge_addresses(): void
    {
        $groups = require base_path('config/trustedproxies.php');

        $this->assertNotEmpty($groups['cloudflare']);
        $this->assertTrue(IpUtils::checkIp('173.245.48.10', $groups['cloudflare']));
        $this->assertTrue(IpUtils::checkIp('2606:4700::1', $groups['cloudflare']));
        $this->assertFalse(IpUtils::checkIp('203.0.113.9', $groups['cloudflare']));

        foreach ($groups['cloudflare'] as $cidr) {
            $this->assertMatchesRegularExpression('#^[0-9a-f:.]+/\d{1,3}$#i', $cidr);
        }
    }

    // APP_DEBUG di produksi ---------------------------------------------------------

    public function test_debug_is_forced_off_in_production_but_left_alone_elsewhere(): void
    {
        config(['app.debug' => true]);
        (new AppServiceProvider($this->app))->boot();
        $this->assertTrue(config('app.debug'), 'Di environment testing/local debug tidak disentuh.');

        $this->app['env'] = 'production';
        config(['app.debug' => true]);
        (new AppServiceProvider($this->app))->boot();

        $this->assertFalse(config('app.debug'));
    }

    // Penggantian bukti transfer -----------------------------------------------------

    private function awaitingVerification(array $overrides = []): VipTransaction
    {
        return $this->paidTransaction(array_merge([
            'status'                    => VipTransaction::STATUS_UNPAID,
            'payment_status'            => VipTransaction::PAY_AWAITING_VERIFICATION,
            'payment_gateway'           => 'manual_transfer',
            'payment_group'             => VipTransaction::GROUP_MANUAL_TRANSFER,
            'paid_at'                   => null,
            'payment_proof_path'        => 'payment-proofs/lama.jpg',
            'payment_proof_uploaded_at' => now()->subMinutes(5),
            'payment_expired_at'        => now()->addHours(5),
            'meta'                      => ['proof_submissions' => 1],
        ], $overrides));
    }

    private function submitProof(VipTransaction $t): void
    {
        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('putFileAs')->andReturn('payment-proofs/baru.jpg');
        $disk->shouldReceive('exists')->andReturn(false);
        $disk->shouldReceive('delete')->andReturn(true);
        Storage::shouldReceive('disk')->andReturn($disk);

        app(PaymentService::class)->submitManualTransferProof($t, UploadedFile::fake()->create('bukti.jpg', 10, 'image/jpeg'), [
            'sender_name' => 'Budi', 'sender_bank' => 'BCA', 'amount' => 11000,
            'transferred_at' => now()->toDateString(), 'note' => null,
        ]);
    }

    public function test_proof_can_be_corrected_shortly_after_upload_but_only_a_few_times(): void
    {
        $this->buildPaymentSchema();
        $t = $this->awaitingVerification();

        $this->submitProof($t); // koreksi sesaat setelah kirim: boleh
        $t->refresh();
        $this->assertSame(2, data_get($t->meta, 'proof_submissions'));
        $this->assertNotNull(data_get($t->meta, 'proof_replaced_at'));

        $this->submitProof($t); // kiriman ke-3: boleh
        $this->assertSame(3, data_get($t->refresh()->meta, 'proof_submissions'));

        $this->expectExceptionMessage('tidak bisa diganti lagi');
        $this->submitProof($t->refresh()); // ke-4: ditolak
    }

    public function test_proof_cannot_be_swapped_after_the_replacement_window(): void
    {
        $this->buildPaymentSchema();
        $t = $this->awaitingVerification(['payment_proof_uploaded_at' => now()->subHours(3)]);

        try {
            $this->submitProof($t);
            $this->fail('Penggantian setelah jendela waktu seharusnya ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tidak bisa diganti lagi', $e->getMessage());
        }

        $this->assertSame('payment-proofs/lama.jpg', $t->refresh()->payment_proof_path, 'Bukti yang sedang diperiksa tidak boleh berubah.');
    }
}
