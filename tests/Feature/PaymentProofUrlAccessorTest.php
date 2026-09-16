<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * VipTransaction::getPaymentProofUrlAttribute() — WAJIB presigned/expiring,
 * TIDAK PERNAH URL publik statis untuk bukti transfer. Model tidak disimpan
 * ke DB (lihat catatan RefreshDatabase di tests/Feature/Auth/SanctumGuardResolutionTest.php
 * — 'vip_transactions' tidak dibuat oleh migration manapun di repo ini).
 */
class PaymentProofUrlAccessorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2_private');
        Storage::fake('public');
    }

    private function transaction(?string $path): VipTransaction
    {
        $transaction = new VipTransaction();
        $transaction->payment_proof_path = $path;

        return $transaction;
    }

    public function test_returns_null_when_no_proof_uploaded(): void
    {
        $this->assertNull($this->transaction(null)->payment_proof_url);
    }

    public function test_returns_presigned_url_when_file_exists_on_r2_private(): void
    {
        Storage::disk('r2_private')->put('payment-proofs/bukti.jpg', 'isi');

        $url = $this->transaction('payment-proofs/bukti.jpg')->payment_proof_url;

        $this->assertNotNull($url);
        // Storage::fake() men-simulasikan temporaryUrl() sebagai URL bertanda
        // waktu kedaluwarsa — buktinya query string 'expiration', bukan cuma
        // asset('storage/...') polos seperti sebelum migrasi.
        $this->assertStringContainsString('expiration=', $url);
    }

    public function test_never_returns_a_plain_public_storage_url_when_migrated(): void
    {
        Storage::disk('r2_private')->put('payment-proofs/bukti.jpg', 'isi');

        $url = $this->transaction('payment-proofs/bukti.jpg')->payment_proof_url;

        $this->assertStringNotContainsString('/storage/payment-proofs/', (string) $url);
    }

    public function test_falls_back_to_legacy_public_disk_url_when_not_yet_migrated(): void
    {
        // Transaksi lama yang belum tersentuh storage:migrate-r2 — berkasnya
        // masih di disk 'public' VPS, belum ada di r2_private sama sekali.
        Storage::disk('public')->put('payment-proofs/lama.jpg', 'isi-lama');

        $url = $this->transaction('payment-proofs/lama.jpg')->payment_proof_url;

        $this->assertStringContainsString('storage/payment-proofs/lama.jpg', (string) $url);
    }

    public function test_returns_null_when_path_set_but_file_missing_on_both_disks(): void
    {
        $this->assertNull($this->transaction('payment-proofs/hilang.jpg')->payment_proof_url);
    }
}
