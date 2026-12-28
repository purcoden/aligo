<?php

namespace Tests\Feature;

use App\Models\Affiliate;
use App\Models\AffiliateAuditLog;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\Customer;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AffiliateHoldingPeriodTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(array $overrides = []): Customer
    {
        $uniq = uniqid();
        $customer = Customer::create(array_merge([
            'name' => 'Pelanggan '.$uniq,
            'username' => 'cust_'.$uniq,
            'email' => "cust.{$uniq}@gmail.com",
            'phone' => '0812'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ], $overrides));

        $customer->forceFill(['email_verified_at' => now()])->save();

        return $customer->fresh();
    }

    private function makeTransaction(Customer $buyer, Affiliate $affiliate, int $sellPrice, int $costPrice, string $paymentStatus = VipTransaction::PAY_PAID, string $status = VipTransaction::STATUS_SUCCESS): VipTransaction
    {
        return VipTransaction::create([
            'reference' => 'ALG-HOLD-'.strtoupper(uniqid()),
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '12345678',
            'quantity' => 1,
            'cost_price' => $costPrice,
            'sell_price' => $sellPrice,
            'payment_amount' => $sellPrice,
            'payment_status' => $paymentStatus,
            'status' => $status,
            'customer_id' => $buyer->id,
            'customer_name' => $buyer->name,
            'customer_email' => $buyer->email,
            'customer_phone' => $buyer->phone,
            'affiliate_id' => $affiliate->id,
            'referral_code_snapshot' => $affiliate->referral_code,
        ]);
    }

    private function makeAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => Role::ADMINISTRATOR]);
        $mod = Module::firstOrCreate(['slug' => 'affiliates'], ['name' => 'Program Affiliate']);
        RolePermission::updateOrCreate(
            ['role_id' => $role->id, 'module_id' => $mod->id],
            ['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1]
        );

        return User::create([
            'name' => 'Admin Affiliate QA',
            'email' => 'admin.aff.'.uniqid().'@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
        ]);
    }

    public function test_commission_formula_exact_integer_arithmetic_and_normalized_phone_self_referral_block(): void
    {
        // Uji ketepatan aritmatika integer (bebas galat float IEEE-754 seperti floor(100 * 0.29) = 28)
        $this->assertSame(29, AffiliateService::calculateCommissionAmount(100, 29.0));
        $this->assertSame(600, AffiliateService::calculateCommissionAmount(3000, 20.0));
        $this->assertSame(66, AffiliateService::calculateCommissionAmount(333, 20.0));
        $this->assertSame(40, AffiliateService::calculateCommissionAmount(200, 20.0));

        $service = app(AffiliateService::class);
        $owner = $this->makeCustomer(['phone' => '081234567890']);
        $affiliate = $service->join($owner, true);

        // Self-referral lintas format nomor HP (+62812... vs 0812...) wajib ditolak
        $samePhoneOtherEmail = $this->makeCustomer(['phone' => '+62 812-3456-7890']);
        $this->assertFalse($service->attributeOnRegister($samePhoneOtherEmail, $affiliate->referral_code));

        $selfTx = $this->makeTransaction($samePhoneOtherEmail, $affiliate, 200000, 50000);
        $this->assertNull($service->processCommissionForTransaction($selfTx));

        // Transaksi valid: margin Rp150.000 x 20% = Rp30.000
        $buyer = $this->makeCustomer();
        $this->assertTrue($service->attributeOnRegister($buyer, $affiliate->referral_code));
        $validTx = $this->makeTransaction($buyer, $affiliate, 200000, 50000);
        $comm = $service->processCommissionForTransaction($validTx);

        $this->assertNotNull($comm);
        $this->assertSame(150000, $comm->margin_snapshot);
        $this->assertSame(30000, $comm->amount);
        $this->assertSame(AffiliateCommission::STATUS_PENDING_CLEARANCE, $comm->status);
    }

    public function test_holding_period_24h_boundary_and_automated_scheduler_command(): void
    {
        $start = Carbon::create(2026, 12, 29, 10, 0, 0);
        $this->travelTo($start);

        $service = app(AffiliateService::class);
        $affiliate = $service->join($this->makeCustomer(), true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $affiliate->referral_code);

        $tx = $this->makeTransaction($buyer, $affiliate, 200000, 50000); // komisi Rp30.000
        $commission = $service->processCommissionForTransaction($tx);

        $this->assertNotNull($commission);
        $this->assertSame(AffiliateCommission::STATUS_PENDING_CLEARANCE, $commission->status);
        $this->assertTrue($commission->available_at->equalTo($start->copy()->addHours(24)));

        // Tepat 1 detik sebelum 24 jam -> tetap Pending, belum Available
        $this->travelTo($start->copy()->addHours(24)->subSecond());
        Artisan::call('affiliate:clear-commissions');

        $commission->refresh();
        $this->assertSame(AffiliateCommission::STATUS_PENDING_CLEARANCE, $commission->status);
        $this->assertNull($commission->cleared_at);

        $beforeBal = $service->balances($affiliate);
        $this->assertSame(30000, $beforeBal['pending_clearance']);
        $this->assertSame(0, $beforeBal['available_balance']);

        // Tepat 24 jam -> scheduler otomatis memindahkan Pending -> Available tanpa user buka halaman
        $this->travelTo($start->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');

        $commission->refresh();
        $this->assertSame(AffiliateCommission::STATUS_AVAILABLE, $commission->status);
        $this->assertNotNull($commission->cleared_at);

        // Audit trail perpindahan saldo tercatat
        $this->assertDatabaseHas('affiliate_audit_logs', [
            'affiliate_id' => $affiliate->id,
            'action' => 'commission.cleared',
        ]);

        // Pastikan command terjadwal pada Laravel Schedule
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'affiliate:clear-commissions'));
        $this->assertTrue($events->isNotEmpty(), 'affiliate:clear-commissions wajib terdaftar di routes/console.php');
    }

    public function test_withdrawal_rejected_when_only_pending_and_deducts_only_available(): void
    {
        $start = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($start);

        $service = app(AffiliateService::class);
        $affiliate = $service->join($this->makeCustomer(), true);
        $affiliate = $service->updatePayoutInfo($affiliate, [
            'payout_channel' => 'BCA',
            'payout_account_number' => '1234567890',
            'payout_account_name' => 'Pemilik Affiliate',
        ]);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $affiliate->referral_code);

        // Transaksi 1: komisi Rp30.000 (Pending)
        $tx1 = $this->makeTransaction($buyer, $affiliate, 200000, 50000);
        $service->processCommissionForTransaction($tx1);

        // Sebelum 24 jam -> withdrawal WAJIB ditolak
        try {
            $service->requestPayout($affiliate, 25000);
            $this->fail('Withdrawal dari saldo Pending seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak mencukupi', $e->getMessage());
        }
        $this->assertSame(0, AffiliatePayout::count());

        // Maju 24 jam: transaksi 1 menjadi Available (Rp30.000)
        $this->travelTo($start->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');

        // Transaksi 2 baru masuk: komisi Rp40.000 (Pending baru)
        $tx2 = $this->makeTransaction($buyer, $affiliate, 250000, 50000);
        $service->processCommissionForTransaction($tx2);

        $mid = $service->balances($affiliate);
        $this->assertSame(30000, $mid['available_balance']);
        $this->assertSame(40000, $mid['pending_clearance']);

        // Mencoba tarik Rp35.000 (> Available Rp30.000 meski Total Rp70.000) -> DITOLAK
        try {
            $service->requestPayout($affiliate, 35000);
            $this->fail('Withdrawal melebihi Saldo Tersedia seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak mencukupi', $e->getMessage());
        }

        // Tarik Rp25.000 -> berhasil, hanya mengurangi Available menjadi Rp5.000, Pending tetap Rp40.000
        $payout = $service->requestPayout($affiliate, 25000);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payout->status);

        $after = $service->balances($affiliate);
        $this->assertSame(5000, $after['available_balance']);
        $this->assertSame(40000, $after['pending_clearance']);
        $this->assertSame(25000, $after['pending_payouts']);
    }

    public function test_repeated_callbacks_and_concurrent_clearance_are_strictly_idempotent(): void
    {
        $start = Carbon::create(2026, 12, 29, 9, 0, 0);
        $this->travelTo($start);

        $service = app(AffiliateService::class);
        $affiliate = $service->join($this->makeCustomer(), true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $affiliate->referral_code);

        $tx = $this->makeTransaction($buyer, $affiliate, 200000, 50000);

        // Callback berulang 3x -> tetap hanya 1 entri kredit
        $c1 = $service->processCommissionForTransaction($tx);
        $c2 = $service->processCommissionForTransaction($tx);
        $c3 = $service->processCommissionForTransaction($tx);
        $this->assertSame($c1->id, $c2->id);
        $this->assertSame($c1->id, $c3->id);
        $this->assertSame(1, AffiliateCommission::where('vip_transaction_id', $tx->id)->count());

        // Maju 24 jam lalu jalankan clearance 2x berturut-turut (simulasi concurrent/overlap)
        $this->travelTo($start->copy()->addHours(24));
        $firstRun = $service->clearMaturedCommissions();
        $secondRun = $service->clearMaturedCommissions();

        $this->assertSame(1, $firstRun);
        $this->assertSame(0, $secondRun);
        $this->assertSame(1, AffiliateAuditLog::where('affiliate_id', $affiliate->id)->where('action', 'commission.cleared')->count());
        $this->assertSame(30000, $service->balances($affiliate)['available_balance']);
    }

    public function test_refund_or_ineligible_transaction_never_becomes_available_after_24h(): void
    {
        $start = Carbon::create(2026, 12, 29, 11, 0, 0);
        $this->travelTo($start);

        $service = app(AffiliateService::class);
        $affiliate = $service->join($this->makeCustomer(), true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $affiliate->referral_code);

        // Kasus A: Refund resmi via reverseCommissionForTransaction() sebelum 24 jam
        $txA = $this->makeTransaction($buyer, $affiliate, 200000, 50000);
        $commA = $service->processCommissionForTransaction($txA);
        $service->reverseCommissionForTransaction($txA, 'Refund pelanggan');

        // Kasus B: Status transaksi berubah menjadi refund/canceled langsung tanpa memanggil reverse sebelumnya
        $txB = $this->makeTransaction($buyer, $affiliate, 200000, 50000);
        $commB = $service->processCommissionForTransaction($txB);
        $txB->forceFill(['payment_status' => VipTransaction::PAY_REFUND, 'status' => VipTransaction::STATUS_CANCELED])->save();

        // Lewati 24 jam & jalankan clearance otomatis
        $this->travelTo($start->copy()->addHours(25));
        $promoted = $service->clearMaturedCommissions();

        $this->assertSame(0, $promoted);
        $this->assertSame(AffiliateCommission::STATUS_CANCELED, $commA->fresh()->status);
        $this->assertSame(AffiliateCommission::STATUS_CANCELED, $commB->fresh()->status);
        $this->assertSame(0, $service->balances($affiliate)['available_balance']);
        $this->assertSame(0, $service->balances($affiliate)['pending_clearance']);
        $this->assertDatabaseHas('affiliate_audit_logs', [
            'affiliate_id' => $affiliate->id,
            'action' => 'commission.clearance_blocked',
        ]);
    }

    public function test_admin_affiliate_and_ledger_consistency_plus_existing_balance_transition_and_ui(): void
    {
        $start = Carbon::create(2026, 12, 29, 12, 0, 0);
        $this->travelTo($start);

        $service = app(AffiliateService::class);
        $owner = $this->makeCustomer();
        $affiliate = $service->join($owner, true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $affiliate->referral_code);

        // 1. Simulasi saldo existing yang SUDAH available sebelum upgrade (tidak boleh rusak/kembali pending)
        $legacyTx = $this->makeTransaction($buyer, $affiliate, 200000, 50000);
        AffiliateCommission::create([
            'affiliate_id' => $affiliate->id,
            'vip_transaction_id' => $legacyTx->id,
            'referred_customer_id' => $buyer->id,
            'entry_type' => AffiliateCommission::ENTRY_CREDIT,
            'status' => AffiliateCommission::STATUS_AVAILABLE,
            'sell_price_snapshot' => 200000,
            'cost_price_snapshot' => 50000,
            'margin_snapshot' => 150000,
            'commission_percent_snapshot' => 20.0,
            'amount' => 30000,
            'available_at' => $start->copy()->subDays(3),
            'cleared_at' => $start->copy()->subDays(3),
        ]);

        // 2. Komisi baru yang masih Pending 24 jam (Rp20.000)
        $newTx = $this->makeTransaction($buyer, $affiliate, 150000, 50000);
        $newComm = $service->processCommissionForTransaction($newTx);

        // Konsistensi saldo: single balances() === batch balancesForMany() === ledger
        $single = $service->balances($affiliate);
        $batch = $service->balancesForMany([$affiliate->id])[$affiliate->id];
        $this->assertSame($single, $batch);
        $this->assertSame(30000, $single['available_balance']);
        $this->assertSame(20000, $single['pending_clearance']);
        $this->assertSame(50000, $single['total_earned']);

        // Halaman Dashboard Affiliate menampilkan Saldo Pending & Saldo Tersedia terpisah + estimasi waktu + penjelasan 24 jam
        $expectedTime = $newComm->available_at->format('d/m/Y H:i');
        $this->actingAs($owner, 'customer')
            ->get(route('storefront.dashboard.affiliate'))
            ->assertOk()
            ->assertSee('Saldo Pending (24 Jam)')
            ->assertSee('Rp20.000')
            ->assertSee('Saldo Tersedia')
            ->assertSee('Rp30.000')
            ->assertSee($expectedTime)
            ->assertSee('Hanya <strong>Saldo Tersedia</strong> yang dapat dicairkan', false);

        // Halaman Admin Affiliate menampilkan saldo konsisten
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'web')
            ->get(route('affiliates.index'))
            ->assertOk()
            ->assertSee('Rp20.000')
            ->assertSee('Rp30.000');
    }
}
