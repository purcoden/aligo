<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\VipTransaction;
use App\Services\Midtrans\PaymentService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kode unik nominal (PaymentService::chargeManualWithUniqueCode()) untuk
 * Transfer Manual & QRIS Manual — lihat migration
 * 2026_09_20_000100_add_unique_code_to_vip_transactions_table.
 *
 * TANPA migrate:fresh/RefreshDatabase: 'vip_transactions' tidak dibuat
 * migration manapun di repo ini (base schema diasumsikan sudah ada di
 * server nyata — lihat catatan yang sama di EmailTemplatesTest &
 * SanctumGuardResolutionTest). Tabelnya dibuat manual di setUp() dengan
 * kolom yang relevan saja + index unik yang sama persis dengan migration
 * aslinya, supaya perilaku constraint-nya teruji sungguhan (bukan mock).
 */
class PaymentUniqueCodeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // PaymentSetting::qris_manual_image_url (Media::publicUrl()) baca
        // disk 'r2_public' — di lingkungan test ini tidak ada kredensial R2
        // ATAUPUN ekstensi `fileinfo` (dibutuhkan Storage::fake() untuk
        // membangun adapter lokal), jadi Storage di-mock langsung di level
        // facade supaya ->disk('r2_public')->url(...) tidak pernah
        // menyentuh Flysystem sungguhan sama sekali.
        Storage::shouldReceive('disk')
            ->with('r2_public')
            ->andReturn(tap(\Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class), function ($mock) {
                $mock->shouldReceive('url')->andReturn('https://example.test/qris-manual.png');
            }));

        Schema::create('vip_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('trx_id', 64)->nullable();
            $table->string('kind', 16)->default('game');
            $table->string('service_code', 64)->nullable();
            $table->string('service_name')->nullable();
            $table->string('target')->nullable();
            $table->string('zone')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('cost_price')->default(0);
            $table->unsignedInteger('sell_price')->default(0);
            $table->string('status', 20)->default('unpaid');
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->string('channel', 10)->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('payment_status', 30)->nullable();
            $table->string('payment_gateway', 30)->nullable();
            $table->string('payment_reference', 64)->nullable();
            $table->unsignedInteger('payment_attempt')->default(0);
            $table->string('payment_method')->nullable();
            $table->unsignedInteger('payment_amount')->default(0);
            $table->unsignedSmallInteger('payment_unique_code')->nullable();
            $table->unsignedBigInteger('payment_unique_scope')->nullable();
            $table->string('payment_group', 20)->nullable();
            $table->string('payment_channel_code', 20)->nullable();
            $table->unsignedInteger('payment_fee')->default(0);
            $table->unsignedBigInteger('manual_transfer_account_id')->nullable();
            $table->string('payment_proof_path')->nullable();
            $table->timestamp('payment_proof_uploaded_at')->nullable();
            $table->string('transfer_sender_name')->nullable();
            $table->string('transfer_sender_bank')->nullable();
            $table->unsignedInteger('transfer_amount')->nullable();
            $table->date('transferred_at')->nullable();
            $table->text('transfer_note')->nullable();
            $table->unsignedBigInteger('payment_verified_by')->nullable();
            $table->timestamp('payment_verified_at')->nullable();
            $table->text('payment_reject_reason')->nullable();
            $table->timestamp('payment_expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['payment_group', 'payment_unique_scope', 'payment_unique_code'],
                'vip_transactions_unique_code_scope_unique'
            );
        });

        Schema::create('manual_transfer_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('bank_name');
            $table->string('account_number');
            $table->string('account_holder');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('priority')->default(0);
            $table->timestamps();
        });

        // Hanya kolom qris_manual_* yang dibaca oleh jalur yang diuji di sini
        // (PaymentSetting::current()->isActive('qris_manual')/feeFor()/
        // minAmountFor()) — cukup ini, tidak perlu replikasi seluruh kolom
        // migration payment_settings asli.
        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->string('qris_manual_fee_type', 10)->default('flat');
            $table->decimal('qris_manual_fee_value', 8, 2)->default(0);
            $table->unsignedInteger('qris_manual_min_amount')->default(0);
            $table->boolean('qris_manual_active')->default(true);
            $table->string('qris_manual_image_path')->nullable();
            $table->string('qris_manual_merchant_name', 120)->nullable();
            $table->string('qris_manual_nmid', 40)->nullable();
            $table->string('qris_manual_note', 190)->nullable();
            $table->timestamps();
        });

        PaymentSetting::create([
            'qris_manual_fee_type'      => 'flat',
            'qris_manual_fee_value'     => 0,
            'qris_manual_min_amount'    => 0,
            'qris_manual_active'        => true,
            'qris_manual_image_path'    => 'qris-manual/test.png',
            'qris_manual_merchant_name' => 'ALIGO TEST',
        ]);
    }

    private function draftTransaction(int $sellPrice = 15_000): VipTransaction
    {
        return VipTransaction::create([
            'reference'      => VipTransaction::newReference(),
            'service_name'   => '100 Diamonds Mobile Legends',
            'target'         => '1963757683',
            'sell_price'     => $sellPrice,
            'status'         => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID,
        ]);
    }

    private function account(string $bank = 'BCA'): ManualTransferAccount
    {
        $account = ManualTransferAccount::create([
            'bank_name'      => $bank,
            'account_number' => '1234567890',
            'account_holder' => 'PT Aligo Digital',
            'is_active'      => true,
        ]);

        return $account;
    }

    public function test_qris_manual_adds_unique_code_on_top_of_base_total(): void
    {
        config(['payment_channels.groups.qris_manual.settings_key' => 'qris_manual']);

        $transaction = $this->draftTransaction(15_000);

        app(PaymentService::class)->charge($transaction, VipTransaction::GROUP_QRIS_MANUAL, 'qris_manual');

        $transaction->refresh();

        $this->assertNotNull($transaction->payment_unique_code);
        $this->assertGreaterThanOrEqual(1, $transaction->payment_unique_code);
        $this->assertLessThanOrEqual(999, $transaction->payment_unique_code);
        $this->assertSame(0, $transaction->payment_unique_scope);
        $this->assertSame(15_000 + $transaction->payment_unique_code, $transaction->payment_amount);
    }

    public function test_two_concurrent_qris_manual_transactions_never_share_a_code(): void
    {
        $a = $this->draftTransaction(15_000);
        $b = $this->draftTransaction(20_000);

        $service = app(PaymentService::class);
        $service->charge($a, VipTransaction::GROUP_QRIS_MANUAL, 'qris_manual');
        $service->charge($b, VipTransaction::GROUP_QRIS_MANUAL, 'qris_manual');

        $a->refresh();
        $b->refresh();

        $this->assertNotNull($a->payment_unique_code);
        $this->assertNotNull($b->payment_unique_code);
        $this->assertNotSame($a->payment_unique_code, $b->payment_unique_code);
        $this->assertNotSame($a->payment_amount, $b->payment_amount);
    }

    public function test_manual_transfer_scope_is_per_account_not_global(): void
    {
        // Paksa pool jadi 1 nilai saja (kode 1) supaya dua transaksi ke
        // rekening BERBEDA yang tetap sukses dapat kode membuktikan
        // scope-nya memang terpisah per rekening, bukan global.
        config(['midtrans.manual_unique_code_max' => 1]);

        $accountA = $this->account('BCA');
        $accountB = $this->account('Mandiri');

        $txA = $this->draftTransaction(10_000);
        $txB = $this->draftTransaction(10_000);

        $service = app(PaymentService::class);
        $service->charge($txA, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $accountA);
        $service->charge($txB, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $accountB);

        $txA->refresh();
        $txB->refresh();

        // Pool cuma 1 nilai (kode 1) tapi KEDUANYA tetap dapat kode --
        // kalau scope-nya kebetulan global bukan per-rekening, salah satu
        // pasti gagal dapat kode (pool sudah habis dipakai yang pertama).
        $this->assertSame(1, $txA->payment_unique_code);
        $this->assertSame(1, $txB->payment_unique_code);
        $this->assertSame($accountA->id, $txA->payment_unique_scope);
        $this->assertSame($accountB->id, $txB->payment_unique_scope);
    }

    public function test_manual_transfer_same_account_never_shares_a_code(): void
    {
        $account = $this->account();

        $txA = $this->draftTransaction(10_000);
        $txB = $this->draftTransaction(12_000);

        $service = app(PaymentService::class);
        $service->charge($txA, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $service->charge($txB, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);

        $txA->refresh();
        $txB->refresh();

        $this->assertNotSame($txA->payment_unique_code, $txB->payment_unique_code);
    }

    public function test_pool_exhaustion_degrades_gracefully_without_throwing(): void
    {
        config(['midtrans.manual_unique_code_max' => 1]);

        $account = $this->account();

        $txA = $this->draftTransaction(10_000);
        $txB = $this->draftTransaction(10_000);

        $service = app(PaymentService::class);
        $service->charge($txA, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        // Pool (cuma kode 1) sudah dipakai txA — txB harus tetap berhasil
        // terbit, hanya saja tanpa kode unik, bukan melempar exception.
        $service->charge($txB, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);

        $txA->refresh();
        $txB->refresh();

        $this->assertSame(1, $txA->payment_unique_code);
        $this->assertNull($txB->payment_unique_code);
        $this->assertNull($txB->payment_unique_scope);
        // payment_amount tetap dasar (tanpa tambahan kode) — bukan 0/gagal.
        $this->assertSame(10_000, $txB->payment_amount);
    }

    public function test_transfer_difference_accessor_still_accounts_for_the_unique_code(): void
    {
        $account = $this->account();
        $transaction = $this->draftTransaction(10_000);

        app(PaymentService::class)->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $transaction->refresh();

        $billed = $transaction->payment_amount; // 10_000 + kode unik

        $transaction->transfer_amount = $billed; // pelanggan transfer PERSIS sesuai tagihan (termasuk kode)
        $this->assertSame(0, $transaction->transfer_difference);

        $transaction->transfer_amount = $billed - 5; // kurang 5 rupiah
        $this->assertSame(-5, $transaction->transfer_difference);
    }

    public function test_code_is_released_without_changing_historical_payment_amount_on_approve(): void
    {
        $account = $this->account();
        $transaction = $this->draftTransaction(10_000);

        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $transaction->refresh();

        $billedAmount = $transaction->payment_amount;
        $this->assertNotNull($transaction->payment_unique_code);

        // trx_id diisi dulu supaya approveManualTransfer() tidak mencoba
        // meneruskan ke provider sungguhan (shouldFulfill = trx_id === null).
        $transaction->forceFill(['trx_id' => 'PRV-TEST-1'])->save();

        $admin = new \App\Models\User(['name' => 'Admin Test']);
        $admin->id = 1;

        $service->approveManualTransfer($transaction, $admin);
        $transaction->refresh();

        $this->assertNull($transaction->payment_unique_code);
        $this->assertNull($transaction->payment_unique_scope);
        $this->assertSame($billedAmount, $transaction->payment_amount, 'payment_amount historis tidak boleh berubah setelah kode dilepas');
    }

    public function test_code_is_released_on_reject(): void
    {
        $account = $this->account();
        $transaction = $this->draftTransaction(10_000);

        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $transaction->refresh();

        $this->assertNotNull($transaction->payment_unique_code);

        $admin = new \App\Models\User(['name' => 'Admin Test']);
        $admin->id = 1;

        $service->rejectManualTransfer($transaction, $admin, 'Nominal tidak sesuai');
        $transaction->refresh();

        $this->assertNull($transaction->payment_unique_code);
        $this->assertNull($transaction->payment_unique_scope);
    }

    public function test_freed_code_can_be_reused_by_a_new_transaction_in_the_same_scope(): void
    {
        config(['midtrans.manual_unique_code_max' => 1]);

        $account = $this->account();
        $service = app(PaymentService::class);

        $txA = $this->draftTransaction(10_000);
        $service->charge($txA, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $txA->refresh();
        $this->assertSame(1, $txA->payment_unique_code);

        $admin = new \App\Models\User(['name' => 'Admin Test']);
        $admin->id = 1;
        $txA->forceFill(['trx_id' => 'PRV-TEST-2'])->save();
        $service->approveManualTransfer($txA, $admin);

        // Slot kode 1 sudah dilepas — transaksi baru di scope yang sama
        // (pool cuma 1 nilai) harus bisa dapat kode lagi, bukan degradasi.
        $txB = $this->draftTransaction(10_000);
        $service->charge($txB, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $txB->refresh();

        $this->assertSame(1, $txB->payment_unique_code);
    }

    // ------------------------------------------------------------------
    // Keamanan flow manual: race antara pelanggan, admin, dan penutupan
    // otomatis. Model "basi" (dimuat sebelum status berubah) mensimulasikan
    // request yang berjalan bersamaan.
    // ------------------------------------------------------------------

    private function admin(): \App\Models\User
    {
        $admin = new \App\Models\User(['name' => 'Admin Test']);
        $admin->id = 1;

        return $admin;
    }

    private function fakeProof(): UploadedFile
    {
        Mail::fake();

        Storage::shouldReceive('disk')->with('r2_private')->andReturn(
            tap(\Mockery::mock(Filesystem::class), function ($mock) {
                $mock->shouldReceive('exists')->andReturn(false);
                $mock->shouldReceive('delete')->andReturn(true);
            })
        );
        Storage::shouldReceive('disk')->with('public')->andReturn(
            tap(\Mockery::mock(Filesystem::class), function ($mock) {
                $mock->shouldReceive('exists')->andReturn(false);
            })
        );

        $file = \Mockery::mock(UploadedFile::class);
        $file->shouldReceive('store')->andReturn('payment-proofs/proof.png');

        return $file;
    }

    /** @return array{sender_name: string, sender_bank: string, amount: int, transferred_at: string, note: ?string} */
    private function proofDetails(): array
    {
        return [
            'sender_name'    => 'Budi',
            'sender_bank'    => 'BCA',
            'amount'         => 10_000,
            'transferred_at' => now()->toDateString(),
            'note'           => null,
        ];
    }

    public function test_submit_proof_moves_unpaid_transaction_to_awaiting_verification(): void
    {
        $transaction = $this->draftTransaction(10_000);
        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $this->account());

        $service->submitManualTransferProof($transaction->refresh(), $this->fakeProof(), $this->proofDetails());

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $transaction->fresh()->payment_status);
    }

    /** Transaksi manual yang sudah dikirim ke kanal $group dan (opsional) ditutup
     *  seperti oleh payments:expire-unpaid, dengan batas waktu $minutesAgo menit lalu. */
    private function expiredManualTransaction(int $minutesAgo, bool $swept = true, string $group = VipTransaction::GROUP_MANUAL_TRANSFER): VipTransaction
    {
        $transaction = $this->draftTransaction(10_000);
        $service = app(PaymentService::class);

        $group === VipTransaction::GROUP_QRIS_MANUAL
            ? $service->charge($transaction, $group, 'qris_manual')
            : $service->charge($transaction, $group, 'manual', $this->account());

        $updates = ['payment_expired_at' => now()->subMinutes($minutesAgo)];

        if ($swept) {
            $updates += [
                'payment_status'       => VipTransaction::PAY_EXPIRED,
                'status'               => VipTransaction::STATUS_CANCELED,
                'payment_unique_code'  => null,
                'payment_unique_scope' => null,
            ];
        }

        VipTransaction::whereKey($transaction->id)->update($updates);

        return $transaction->refresh();
    }

    public function test_late_proof_within_grace_reopens_for_admin_review_without_paying_or_reassigning_code(): void
    {
        $transaction = $this->expiredManualTransaction(30);
        $billed = $transaction->payment_amount;

        $this->assertTrue($transaction->is_late_proof_window_open);

        app(PaymentService::class)->submitManualTransferProof($transaction, $this->fakeProof(), $this->proofDetails());

        $fresh = $transaction->fresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $fresh->payment_status);
        $this->assertSame(VipTransaction::STATUS_UNPAID, $fresh->status);
        $this->assertTrue($fresh->is_late_payment);
        $this->assertNull($fresh->paid_at, 'Pembayaran terlambat tidak boleh otomatis lunas.');
        $this->assertNull($fresh->payment_unique_code, 'Kode unik tidak boleh dipasang ulang.');
        $this->assertNull($fresh->payment_unique_scope);
        $this->assertSame($billed, $fresh->payment_amount);
        $this->assertStringContainsString('terlambat', (string) $fresh->note);
    }

    public function test_late_proof_can_be_corrected_within_grace_but_not_after_it(): void
    {
        $service = app(PaymentService::class);
        $transaction = $this->expiredManualTransaction(30);
        $service->submitManualTransferProof($transaction, $this->fakeProof(), $this->proofDetails());

        // Salah isi: kirim ulang dalam masa tenggang masih boleh.
        $corrected = $this->proofDetails();
        $corrected['sender_name'] = 'Budi Santoso';
        $service->submitManualTransferProof($transaction->refresh(), $this->fakeProof(), $corrected);
        $this->assertSame('Budi Santoso', $transaction->fresh()->transfer_sender_name);
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $transaction->fresh()->payment_status);

        // Setelah masa tenggang habis, kiriman ulang ditolak dan data lama utuh.
        VipTransaction::whereKey($transaction->id)->update(['payment_expired_at' => now()->subMinutes(200)]);

        try {
            $service->submitManualTransferProof($transaction->fresh(), $this->fakeProof(), $this->proofDetails());
            $this->fail('Kiriman ulang setelah masa tenggang harus ditolak.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $this->assertSame('Budi Santoso', $transaction->fresh()->transfer_sender_name);
    }

    public function test_on_time_awaiting_verification_gets_no_grace_after_expiry(): void
    {
        $transaction = $this->draftTransaction(10_000);
        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $this->account());
        $service->submitManualTransferProof($transaction->refresh(), $this->fakeProof(), $this->proofDetails());

        VipTransaction::whereKey($transaction->id)->update(['payment_expired_at' => now()->subMinutes(10)]);

        $this->assertFalse($transaction->fresh()->is_late_payment);
        $this->assertFalse($transaction->fresh()->is_late_proof_window_open);
    }

    public function test_late_proof_still_needs_explicit_admin_approval_and_can_be_rejected(): void
    {
        $service = app(PaymentService::class);

        $approved = $this->expiredManualTransaction(30);
        $service->submitManualTransferProof($approved, $this->fakeProof(), $this->proofDetails());
        $approved->refresh()->forceFill(['trx_id' => 'PRV-LATE'])->save(); // tidak memanggil provider
        $service->approveManualTransfer($approved, $this->admin());
        $this->assertSame(VipTransaction::PAY_PAID, $approved->fresh()->payment_status);

        $rejected = $this->expiredManualTransaction(30);
        $service->submitManualTransferProof($rejected, $this->fakeProof(), $this->proofDetails());
        $service->rejectManualTransfer($rejected->refresh(), $this->admin(), 'Dana tidak masuk');
        $this->assertSame(VipTransaction::PAY_FAILED, $rejected->fresh()->payment_status);
    }

    public function test_late_proof_is_accepted_for_pending_transaction_not_yet_swept_by_the_command(): void
    {
        $transaction = $this->expiredManualTransaction(10, swept: false);
        $code = $transaction->payment_unique_code;

        $this->assertSame(VipTransaction::PAY_UNPAID, $transaction->payment_status);

        app(PaymentService::class)->submitManualTransferProof($transaction, $this->fakeProof(), $this->proofDetails());

        $fresh = $transaction->fresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $fresh->payment_status);
        $this->assertTrue($fresh->is_late_payment);
        $this->assertSame($code, $fresh->payment_unique_code, 'Kode yang belum dilepas tetap milik transaksi ini.');
    }

    public function test_late_proof_works_for_qris_manual_too(): void
    {
        $transaction = $this->expiredManualTransaction(45, group: VipTransaction::GROUP_QRIS_MANUAL);

        app(PaymentService::class)->submitManualTransferProof($transaction, $this->fakeProof(), $this->proofDetails());

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $transaction->fresh()->payment_status);
        $this->assertTrue($transaction->fresh()->is_late_payment);
    }

    public function test_proof_after_the_grace_period_is_rejected_and_state_is_untouched(): void
    {
        $transaction = $this->expiredManualTransaction(121); // masa tenggang 2 jam = 120 menit

        $this->assertFalse($transaction->is_late_proof_window_open);

        try {
            app(PaymentService::class)->submitManualTransferProof($transaction, $this->fakeProof(), $this->proofDetails());
            $this->fail('Bukti setelah masa tenggang harus ditolak.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $fresh = $transaction->fresh();
        $this->assertSame(VipTransaction::PAY_EXPIRED, $fresh->payment_status);
        $this->assertFalse($fresh->is_late_payment);
    }

    public function test_grace_boundary_and_disabled_grace(): void
    {
        $this->assertTrue($this->expiredManualTransaction(119)->is_late_proof_window_open);
        $this->assertFalse($this->expiredManualTransaction(121)->is_late_proof_window_open);

        config(['midtrans.manual_late_proof_grace_minutes' => 0]);
        $this->assertFalse($this->expiredManualTransaction(1)->is_late_proof_window_open);
    }

    public function test_rejected_or_already_forwarded_transactions_get_no_grace(): void
    {
        $rejected = $this->expiredManualTransaction(30, swept: false);
        VipTransaction::whereKey($rejected->id)->update(['payment_status' => VipTransaction::PAY_FAILED]);
        $this->assertFalse($rejected->fresh()->is_late_proof_window_open);

        try {
            app(PaymentService::class)->submitManualTransferProof($rejected->fresh(), $this->fakeProof(), $this->proofDetails());
            $this->fail('Pesanan yang ditolak tidak boleh menerima bukti.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $forwarded = $this->expiredManualTransaction(30, swept: false);
        VipTransaction::whereKey($forwarded->id)->update(['trx_id' => 'PRV-1']);
        $this->assertFalse($forwarded->fresh()->is_late_proof_window_open);
    }

    public function test_grace_never_applies_to_gateway_transactions(): void
    {
        $transaction = $this->draftTransaction(10_000);
        VipTransaction::whereKey($transaction->id)->update([
            'payment_group'      => VipTransaction::GROUP_QRIS,
            'payment_status'     => VipTransaction::PAY_EXPIRED,
            'payment_expired_at' => now()->subMinutes(10),
        ]);

        $this->assertFalse($transaction->fresh()->is_late_proof_window_open);

        try {
            app(PaymentService::class)->submitManualTransferProof($transaction->fresh(), $this->fakeProof(), $this->proofDetails());
            $this->fail('Kanal gateway tidak memakai konfirmasi manual.');
        } catch (\RuntimeException) {
            // diharapkan
        }
    }

    public function test_race_sweep_between_page_load_and_upload_lands_in_review_flagged_as_late(): void
    {
        $transaction = $this->draftTransaction(10_000);
        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $this->account());

        // Request pelanggan memuat model saat masih "menunggu pembayaran"...
        $stale = VipTransaction::find($transaction->id);

        // ...lalu batas waktu lewat dan payments:expire-unpaid menutupnya.
        VipTransaction::whereKey($transaction->id)->update([
            'payment_expired_at'   => now()->subMinutes(5),
            'payment_status'       => VipTransaction::PAY_EXPIRED,
            'status'               => VipTransaction::STATUS_CANCELED,
            'payment_unique_code'  => null,
            'payment_unique_scope' => null,
        ]);

        $service->submitManualTransferProof($stale, $this->fakeProof(), $this->proofDetails());

        $fresh = $transaction->fresh();
        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $fresh->payment_status);
        $this->assertTrue($fresh->is_late_payment, 'Harus ditandai terlambat, bukan lolos seperti tepat waktu.');
        $this->assertNull($fresh->paid_at);
    }

    public function test_expire_command_does_not_close_a_transaction_reopened_by_a_late_proof(): void
    {
        $transaction = $this->expiredManualTransaction(30, swept: false);
        app(PaymentService::class)->submitManualTransferProof($transaction, $this->fakeProof(), $this->proofDetails());

        $this->artisan('payments:expire-unpaid')->assertSuccessful();

        $this->assertSame(VipTransaction::PAY_AWAITING_VERIFICATION, $transaction->fresh()->payment_status);
    }

    public function test_proof_upload_after_grace_cannot_resurrect_a_closed_transaction_even_with_a_stale_model(): void
    {
        $transaction = $this->draftTransaction(10_000);
        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $this->account());

        $stale = VipTransaction::find($transaction->id); // masih "menunggu pembayaran" di memori

        VipTransaction::whereKey($transaction->id)->update([
            'payment_expired_at'   => now()->subMinutes(300),
            'payment_status'       => VipTransaction::PAY_EXPIRED,
            'status'               => VipTransaction::STATUS_CANCELED,
            'payment_unique_code'  => null,
            'payment_unique_scope' => null,
        ]);

        try {
            $service->submitManualTransferProof($stale, $this->fakeProof(), $this->proofDetails());
            $this->fail('Bukti di luar masa tenggang tidak boleh diterima.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $this->assertSame(VipTransaction::PAY_EXPIRED, $transaction->fresh()->payment_status);
    }

    public function test_approve_cannot_revive_a_transaction_the_admin_already_rejected(): void
    {
        $transaction = $this->draftTransaction(10_000);
        $service = app(PaymentService::class);
        $service->charge($transaction, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $this->account());
        $service->submitManualTransferProof($transaction->refresh(), $this->fakeProof(), $this->proofDetails());

        $stale = VipTransaction::find($transaction->id);

        $service->rejectManualTransfer($transaction->refresh(), $this->admin(), 'Nominal tidak sesuai');

        try {
            $service->approveManualTransfer($stale, $this->admin());
            $this->fail('Menyetujui transaksi yang sudah ditolak harus gagal.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $fresh = $transaction->fresh();
        $this->assertSame(VipTransaction::PAY_FAILED, $fresh->payment_status);
        $this->assertNull($fresh->paid_at);
    }

    public function test_awaiting_verification_transaction_keeps_its_code_out_of_the_pool(): void
    {
        config(['midtrans.manual_unique_code_max' => 1]);

        $account = $this->account();
        $service = app(PaymentService::class);

        $txA = $this->draftTransaction(10_000);
        $service->charge($txA, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);
        $service->submitManualTransferProof($txA->refresh(), $this->fakeProof(), $this->proofDetails());

        // Kode txA masih terpegang (menunggu verifikasi): txB tidak boleh
        // bentrok / melempar QueryException, cukup terbit tanpa kode.
        $txB = $this->draftTransaction(10_000);
        $service->charge($txB, VipTransaction::GROUP_MANUAL_TRANSFER, 'manual', $account);

        $this->assertSame(1, $txA->fresh()->payment_unique_code);
        $this->assertNull($txB->fresh()->payment_unique_code);
        $this->assertSame(10_000, $txB->fresh()->payment_amount);
    }
}
