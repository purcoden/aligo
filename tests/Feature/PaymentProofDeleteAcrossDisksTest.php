<?php

namespace Tests\Feature;

use App\Services\Midtrans\MidtransClient;
use App\Services\Midtrans\PaymentService;
use App\Services\Vipayment\OrderService;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\TestCase;

/**
 * PaymentService::deletePreviousProof() — dipanggil saat pelanggan
 * mengunggah ulang bukti transfer. Harus mengecek 'r2_private' (lokasi
 * normal setelah cutover R2) DULU, baru fallback ke 'public' (transaksi
 * lama yang belum tersentuh storage:migrate-r2) — dan tidak pernah gagal
 * diam-diam kalau berkasnya sudah tidak ada di manapun.
 *
 * Diuji lewat Reflection (method private) supaya tidak perlu membangun
 * seluruh siklus submitManualTransferProof() yang butuh tabel
 * 'vip_transactions' sungguhan (tidak ada migration pembuatnya di repo ini
 * — lihat catatan di tests/Feature/Auth/SanctumGuardResolutionTest.php).
 */
class PaymentProofDeleteAcrossDisksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2_private');
        Storage::fake('public');
    }

    private function service(): PaymentService
    {
        return new PaymentService(
            app(MidtransClient::class),
            app(OrderService::class),
        );
    }

    private function callDeletePreviousProof(PaymentService $service, string $path): void
    {
        $method = new ReflectionMethod(PaymentService::class, 'deletePreviousProof');
        $method->setAccessible(true);
        $method->invoke($service, $path);
    }

    public function test_deletes_from_r2_private_when_present_there(): void
    {
        Storage::disk('r2_private')->put('payment-proofs/x.jpg', 'isi');

        $this->callDeletePreviousProof($this->service(), 'payment-proofs/x.jpg');

        Storage::disk('r2_private')->assertMissing('payment-proofs/x.jpg');
    }

    public function test_falls_back_to_public_disk_for_legacy_unmigrated_proof(): void
    {
        Storage::disk('public')->put('payment-proofs/lama.jpg', 'isi-lama');

        $this->callDeletePreviousProof($this->service(), 'payment-proofs/lama.jpg');

        Storage::disk('public')->assertMissing('payment-proofs/lama.jpg');
    }

    public function test_does_nothing_and_does_not_throw_when_file_missing_everywhere(): void
    {
        $this->callDeletePreviousProof($this->service(), 'payment-proofs/tidak-ada.jpg');

        $this->assertTrue(true); // Sekadar memastikan tidak ada exception.
    }

    public function test_prefers_r2_private_over_public_when_both_somehow_have_the_same_path(): void
    {
        Storage::disk('r2_private')->put('payment-proofs/dobel.jpg', 'versi-r2');
        Storage::disk('public')->put('payment-proofs/dobel.jpg', 'versi-lama');

        $this->callDeletePreviousProof($this->service(), 'payment-proofs/dobel.jpg');

        Storage::disk('r2_private')->assertMissing('payment-proofs/dobel.jpg');
        // Cabang public tidak pernah tersentuh kalau r2_private sudah match —
        // versi lama di 'public' sengaja dibiarkan (bukan tanggung jawab
        // fungsi ini untuk membersihkan disk lama sekaligus).
        Storage::disk('public')->assertExists('payment-proofs/dobel.jpg');
    }
}
