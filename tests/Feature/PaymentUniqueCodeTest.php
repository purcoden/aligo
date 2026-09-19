<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\VipTransaction;
use App\Services\Midtrans\PaymentService;
use Illuminate\Database\Schema\Blueprint;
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
}
