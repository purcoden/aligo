<?php

namespace Tests\Feature;

use App\Models\Affiliate;
use App\Models\AffiliateAuditLog;
use App\Models\AffiliateCommission;
use App\Models\AffiliateDeficitAdjustment;
use App\Models\AffiliatePayout;
use App\Models\Customer;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AffiliateReversalLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(): Customer
    {
        $uniq = uniqid();
        $customer = Customer::create([
            'name' => 'Pelanggan '.$uniq,
            'username' => 'rev_'.$uniq,
            'email' => "rev.{$uniq}@gmail.com",
            'phone' => '0812'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        return $customer->fresh();
    }

    private function makeAffiliateWithPayoutAccount(AffiliateService $service): Affiliate
    {
        $aff = $service->join($this->makeCustomer(), true);

        return $service->updatePayoutInfo($aff, [
            'payout_channel' => 'BCA',
            'payout_account_number' => '8880123456',
            'payout_account_name' => 'Affiliate Reversal QA',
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
            'name' => 'Admin Reversal QA',
            'email' => 'admin.rev.'.uniqid().'@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
        ]);
    }

    private function makeTransaction(Customer $buyer, Affiliate $affiliate, int $sellPrice, int $costPrice): VipTransaction
    {
        return VipTransaction::create([
            'reference' => 'ALG-REV-'.strtoupper(uniqid()),
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '12345678',
            'quantity' => 1,
            'cost_price' => $costPrice,
            'sell_price' => $sellPrice,
            'payment_amount' => $sellPrice,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_id' => $buyer->id,
            'customer_name' => $buyer->name,
            'customer_email' => $buyer->email,
            'customer_phone' => $buyer->phone,
            'affiliate_id' => $affiliate->id,
            'referral_code_snapshot' => $affiliate->referral_code,
        ]);
    }

    public function test_scenario_1_refund_before_available_cancels_pending_and_never_clears(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $aff = $this->makeAffiliateWithPayoutAccount($service);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx = $this->makeTransaction($buyer, $aff, 200000, 50000); // komisi Rp30.000
        $credit = $service->processCommissionForTransaction($tx);
        $this->assertSame(AffiliateCommission::STATUS_PENDING_CLEARANCE, $credit->status);

        // Refund pada jam ke-6 (sebelum 24 jam)
        $this->travelTo($t0->copy()->addHours(6));
        $rev = $service->reverseCommissionForTransaction($tx, 'Refund sebelum clearance');

        $this->assertNotNull($rev);
        $this->assertSame(-30000, $rev->amount);
        $this->assertSame(AffiliateCommission::STATUS_CANCELED, $credit->fresh()->status);

        // Lewati 24 jam -> tetap tidak pernah menjadi Available
        $this->travelTo($t0->copy()->addHours(25));
        $this->assertSame(0, $service->clearMaturedCommissions());

        $bal = $service->balances($aff);
        $this->assertSame(0, $bal['pending_clearance']);
        $this->assertSame(0, $bal['available_balance']);
        $this->assertSame(0, $bal['total_earned']);
        $this->assertSame(30000, $bal['reversed_total']);
        $this->assertSame($bal, $service->balancesForMany([$aff->id])[$aff->id]);
    }

    public function test_scenario_2_and_3_refund_after_available_without_payout_deducts_only_reversed_commission(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $aff = $this->makeAffiliateWithPayoutAccount($service);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx1 = $this->makeTransaction($buyer, $aff, 200000, 50000); // Rp30.000
        $tx2 = $this->makeTransaction($buyer, $aff, 175000, 50000); // Rp25.000
        $c1 = $service->processCommissionForTransaction($tx1);
        $service->processCommissionForTransaction($tx2);

        // Lewati 24 jam -> keduanya Available (total Rp55.000)
        $this->travelTo($t0->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');
        $this->assertSame(55000, $service->balances($aff)['available_balance']);

        // Refund hanya Tx1 (Rp30.000) -> Available tersisa tepat Rp25.000
        $service->reverseCommissionForTransaction($tx1, 'Refund setelah clearance');

        $this->assertSame(AffiliateCommission::STATUS_REVERSED, $c1->fresh()->status);
        $bal = $service->balances($aff);
        $this->assertSame(25000, $bal['available_balance']);
        $this->assertSame(25000, $bal['total_earned']);
        $this->assertSame(30000, $bal['reversed_total']);
        $this->assertSame($bal, $service->balancesForMany([$aff->id])[$aff->id]);
    }

    public function test_scenario_4_refund_while_payout_pending_blocks_approval_and_preserves_history(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $aff = $this->makeAffiliateWithPayoutAccount($service);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx = $this->makeTransaction($buyer, $aff, 200000, 50000); // Rp30.000
        $service->processCommissionForTransaction($tx);

        $this->travelTo($t0->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');

        // Affiliate ajukan payout Rp30.000 (status = pending)
        $payout = $service->requestPayout($aff, 30000);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payout->status);
        $this->assertSame(0, $service->balances($aff)['available_balance']);
        $this->assertSame(30000, $service->balances($aff)['pending_payouts']);

        // SEBELUM admin menyetujui, transaksi asal di-refund!
        $service->reverseCommissionForTransaction($tx, 'Refund saat payout pending');

        // Payout pending TIDAK dihapus destruktif, tetapi sinyal audit dicatat
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payout->fresh()->status);
        $this->assertDatabaseHas('affiliate_audit_logs', [
            'affiliate_id' => $aff->id,
            'action' => 'commission.reversed_with_pending_payout',
        ]);

        // Admin mencoba menyetujui payout -> WAJIB DIBLOKIR oleh sistem!
        try {
            $service->approvePayout($payout, $admin, 'TRF-SHOULD-BLOCK');
            $this->fail('approvePayout seharusnya ditolak karena komisi asal telah direversal.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak lagi mencukupi', $e->getMessage());
        }

        // Status payout tetap pending dan audit blokir tercatat permanen
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payout->fresh()->status);
        $this->assertDatabaseHas('affiliate_audit_logs', [
            'affiliate_id' => $aff->id,
            'action' => 'payout.approve_blocked_insufficient_balance',
        ]);

        // Admin kemudian menolak payout secara resmi -> histori utuh, saldo tetap Rp0 (non-negatif)
        $rejected = $service->rejectPayout($payout, $admin, 'Komisi asal telah direversal akibat refund');
        $this->assertSame(AffiliatePayout::STATUS_REJECTED, $rejected->status);

        $bal = $service->balances($aff);
        $this->assertSame(0, $bal['available_balance']);
        $this->assertSame(0, $bal['pending_payouts']);
        $this->assertSame(0, $bal['withdrawn_total']);
        $this->assertSame(30000, $bal['reversed_total']);
        $this->assertSame($bal, $service->balancesForMany([$aff->id])[$aff->id]);
    }

    public function test_scenario_5_refund_after_approved_payout_keeps_payout_intact_and_logs_deficit(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $aff = $this->makeAffiliateWithPayoutAccount($service);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx = $this->makeTransaction($buyer, $aff, 200000, 50000); // Rp30.000
        $service->processCommissionForTransaction($tx);

        $this->travelTo($t0->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');

        $payout = $service->requestPayout($aff, 30000);
        $service->approvePayout($payout, $admin, 'BCA-TRF-998877');

        // Setelah payout disetujui & dibayarkan, transaksi asal di-refund
        $service->reverseCommissionForTransaction($tx, 'Refund pasca payout dibayarkan');

        // Payout approved TIDAK dihapus atau diubah diam-diam
        $payout->refresh();
        $this->assertSame(AffiliatePayout::STATUS_APPROVED, $payout->status);
        $this->assertSame('BCA-TRF-998877', $payout->payment_reference);

        // Defisit pasca-payout tercatat di audit trail, saldo tampil non-negatif (Rp0)
        $this->assertDatabaseHas('affiliate_audit_logs', [
            'affiliate_id' => $aff->id,
            'action' => 'commission.reversed_after_payout_deficit',
        ]);

        $bal = $service->balances($aff);
        $this->assertSame(0, $bal['available_balance']);
        $this->assertSame(30000, $bal['withdrawn_total']);
        $this->assertSame(30000, $bal['reversed_total']);
        $this->assertSame($bal, $service->balancesForMany([$aff->id])[$aff->id]);
    }

    public function test_scenario_6_and_7_repeated_reversals_and_serialized_payout_guards(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $aff = $this->makeAffiliateWithPayoutAccount($service);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx1 = $this->makeTransaction($buyer, $aff, 200000, 50000); // Rp30.000
        $tx2 = $this->makeTransaction($buyer, $aff, 200000, 50000); // Rp30.000
        $service->processCommissionForTransaction($tx1);
        $service->processCommissionForTransaction($tx2);

        $this->travelTo($t0->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');
        $this->assertSame(60000, $service->balances($aff)['available_balance']);

        // Callback refund Tx1 terkirim berulang 3x -> strictly idempotent
        $r1 = $service->reverseCommissionForTransaction($tx1, 'Refund callback #1');
        $r2 = $service->reverseCommissionForTransaction($tx1, 'Refund callback #2');
        $r3 = $service->reverseCommissionForTransaction($tx1, 'Refund callback #3');
        $this->assertSame($r1->id, $r2->id);
        $this->assertSame($r1->id, $r3->id);
        $this->assertSame(1, AffiliateCommission::where('vip_transaction_id', $tx1->id)->where('entry_type', AffiliateCommission::ENTRY_REVERSAL)->count());
        $this->assertSame(1, AffiliateAuditLog::where('affiliate_id', $aff->id)->where('action', 'commission.reversed')->count());

        // Sisa saldo Rp30.000 -> dua pengajuan payout Rp25.000 berturut-turut: hanya 1 yang boleh lolos
        $p1 = $service->requestPayout($aff, 25000);
        $this->assertSame(25000, $p1->amount);

        try {
            $service->requestPayout($aff, 25000);
            $this->fail('Pengajuan payout kedua melebihi sisa saldo seharusnya ditolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak mencukupi', $e->getMessage());
        }

        $bal = $service->balances($aff);
        $this->assertSame(5000, $bal['available_balance']);
        $this->assertSame(25000, $bal['pending_payouts']);
        $this->assertSame($bal, $service->balancesForMany([$aff->id])[$aff->id]);
    }

    public function test_option_c_auto_offset_partial_and_full_hold_review_admin_release_and_dashboard_sync(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();

        // Affiliate 1: mengalami refund pasca-payout (Opsi C)
        $owner1 = $this->makeCustomer();
        $aff1 = $service->updatePayoutInfo($service->join($owner1, true), [
            'payout_channel' => 'BCA',
            'payout_account_number' => '1112223334',
            'payout_account_name' => 'Aff Hold QA',
        ]);
        $buyer1 = $this->makeCustomer();
        $service->attributeOnRegister($buyer1, $aff1->referral_code);

        // Affiliate 2: sehat tanpa defisit (harus tetap bisa tarik normal)
        $owner2 = $this->makeCustomer();
        $aff2 = $service->updatePayoutInfo($service->join($owner2, true), [
            'payout_channel' => 'DANA',
            'payout_account_number' => '081299990000',
            'payout_account_name' => 'Aff Normal QA',
        ]);
        $buyer2 = $this->makeCustomer();
        $service->attributeOnRegister($buyer2, $aff2->referral_code);

        // 1. Tx1 Rp30.000 (Aff1) & TxNormal Rp30.000 (Aff2) -> clearance 24 jam
        $tx1 = $this->makeTransaction($buyer1, $aff1, 200000, 50000);
        $txNorm = $this->makeTransaction($buyer2, $aff2, 200000, 50000);
        $service->processCommissionForTransaction($tx1);
        $service->processCommissionForTransaction($txNorm);

        $this->travelTo($t0->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');

        // Aff1 cairkan Rp30.000 -> approved
        $payout1 = $service->requestPayout($aff1, 30000);
        $service->approvePayout($payout1, $admin, 'BCA-PAID-001');

        // 2. Tx1 di-refund SETELAH payout dibayarkan -> defisit Rp30.000 + payout_hold=true
        $service->reverseCommissionForTransaction($tx1, 'Chargeback pasca payout');
        $aff1->refresh();
        $this->assertTrue($aff1->isPayoutHeld());
        $this->assertSame(1, AffiliateDeficitAdjustment::where('affiliate_id', $aff1->id)->count());
        $this->assertSame(30000, AffiliateDeficitAdjustment::where('affiliate_id', $aff1->id)->value('deficit_amount'));

        // Payout lama TIDAK berubah / tidak dihapus
        $this->assertSame(AffiliatePayout::STATUS_APPROVED, $payout1->fresh()->status);

        // 3. Auto-offset sebagian: Tx2 menghasilkan komisi Rp20.000 -> setelah 24 jam menutup sebagian defisit
        $tx2 = $this->makeTransaction($buyer1, $aff1, 150000, 50000); // Rp20.000
        $service->processCommissionForTransaction($tx2);
        $this->travelTo($t0->copy()->addHours(48));
        Artisan::call('affiliate:clear-commissions');

        $bPartial = $service->balances($aff1);
        $this->assertSame(30000, $bPartial['deficit_recorded_total']);
        $this->assertSame(20000, $bPartial['deficit_offset_total']);
        $this->assertSame(10000, $bPartial['deficit_remaining']);
        $this->assertSame(0, $bPartial['available_balance']);
        $this->assertSame($bPartial, $service->balancesForMany([$aff1->id])[$aff1->id]);

        // 4. Auto-offset penuh: Tx3 menghasilkan komisi Rp35.000 -> sisa Rp10.000 tertutup, Rp25.000 masuk Available
        $tx3 = $this->makeTransaction($buyer1, $aff1, 225000, 50000); // Rp35.000
        $service->processCommissionForTransaction($tx3);
        $this->travelTo($t0->copy()->addHours(72));
        Artisan::call('affiliate:clear-commissions');

        $bFull = $service->balances($aff1);
        $this->assertSame(30000, $bFull['deficit_recorded_total']);
        $this->assertSame(30000, $bFull['deficit_offset_total']);
        $this->assertSame(0, $bFull['deficit_remaining']);
        $this->assertSame(25000, $bFull['available_balance']);
        $this->assertTrue($aff1->fresh()->isPayoutHeld(), 'Hold tetap aktif walau defisit sudah tertutup sampai admin menyelesaikan.');

        // Penarikan Aff1 tetap DITOLAK selama hold belum diselesaikan admin
        try {
            $service->requestPayout($aff1, 25000);
            $this->fail('Payout seharusnya ditolak selama payout_hold=true.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ditahan', $e->getMessage());
        }

        // Sementara Aff2 (tanpa defisit/hold) tetap bisa tarik Rp25.000 secara normal
        $payoutNorm = $service->requestPayout($aff2, 25000);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payoutNorm->status);

        // 5. Sinkronisasi globalSummary() & Dashboard Member + Dashboard Admin
        $summary = $service->globalSummary();
        $this->assertSame(1, $summary['held_affiliates']);
        $this->assertSame(30000, $summary['deficit_recorded_total']);
        $this->assertSame(30000, $summary['deficit_offset_total']);
        $this->assertSame(0, $summary['deficit_remaining_total']);
        $this->assertSame(30000, $summary['available_commission_amount']); // Aff1 25.000 + Aff2 5.000

        $this->actingAs($owner1, 'customer')
            ->get(route('storefront.dashboard.affiliate'))
            ->assertOk()
            ->assertSee('Penarikan Komisi Sedang Ditahan')
            ->assertSee('Penyesuaian Defisit')
            ->assertSee($tx1->reference)
            ->assertSee('Rp30.000')
            ->assertSee('Rp25.000');

        $this->actingAs($admin, 'web')
            ->get(route('affiliates.index'))
            ->assertOk()
            ->assertSee('Affiliate Ditahan')
            ->assertSee($aff1->referral_code)
            ->assertSee($tx1->reference)
            ->assertSee('Selesaikan &amp; Buka Pencairan', false);

        // 6. Admin menyelesaikan review & membuka kembali pencairan via route resmi
        $this->actingAs($admin, 'web')
            ->post(route('affiliates.resolve-hold', $aff1), [
                'resolution_note' => 'Bukti refund diverifikasi dan defisit telah tertutup penuh via auto-offset.',
            ])
            ->assertRedirect(route('affiliates.index'));

        $aff1->refresh();
        $this->assertFalse($aff1->isPayoutHeld());
        $this->assertNotNull($aff1->payout_hold_resolved_at);
        $this->assertSame($admin->id, $aff1->payout_hold_resolved_by);
        // Defisit adjustment TIDAK dihapus (immutable)
        $this->assertSame(1, AffiliateDeficitAdjustment::where('affiliate_id', $aff1->id)->count());
        $this->assertDatabaseHas('affiliate_audit_logs', [
            'affiliate_id' => $aff1->id,
            'action' => 'affiliate.payout_hold_resolved',
        ]);

        // Dashboard member langsung mencerminkan hold terbuka & penarikan Rp25.000 kini berhasil
        $this->actingAs($owner1, 'customer')
            ->get(route('storefront.dashboard.affiliate'))
            ->assertOk()
            ->assertDontSee('Penarikan Komisi Sedang Ditahan');

        $payoutAfterResolve = $service->requestPayout($aff1, 25000);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payoutAfterResolve->status);
        $this->assertSame(0, $service->balances($aff1)['available_balance']);
    }

    public function test_resolve_hold_security_rbac_validation_and_anti_self_tampering(): void
    {
        $t0 = Carbon::create(2026, 12, 29, 8, 0, 0);
        $this->travelTo($t0);

        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();

        // Viewer-only admin (can_view=1, can_edit=0)
        $viewerRole = Role::create(['name' => 'Affiliate Viewer']);
        $mod = Module::firstOrCreate(['slug' => 'affiliates'], ['name' => 'Program Affiliate']);
        RolePermission::create([
            'role_id' => $viewerRole->id,
            'module_id' => $mod->id,
            'can_view' => 1,
            'can_create' => 0,
            'can_edit' => 0,
            'can_delete' => 0,
        ]);
        $viewerAdmin = User::create([
            'name' => 'Viewer Admin',
            'email' => 'viewer.aff.'.uniqid().'@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $viewerRole->id,
        ]);

        $owner = $this->makeCustomer();
        $aff = $service->updatePayoutInfo($service->join($owner, true), [
            'payout_channel' => 'BCA',
            'payout_account_number' => '7778889990',
            'payout_account_name' => 'Aff Security QA',
        ]);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx = $this->makeTransaction($buyer, $aff, 200000, 50000);
        $service->processCommissionForTransaction($tx);
        $this->travelTo($t0->copy()->addHours(24));
        Artisan::call('affiliate:clear-commissions');
        $payout = $service->requestPayout($aff, 30000);
        $service->approvePayout($payout, $admin, 'BCA-SEC-01');
        $service->reverseCommissionForTransaction($tx, 'Refund pasca payout');

        $aff->refresh();
        $this->assertTrue($aff->isPayoutHeld());

        // 1. Mass-assignment protection: payout_hold tidak bisa diubah lewat fill()
        $aff->fill(['payout_hold' => false, 'payout_hold_reason' => null]);
        $this->assertTrue($aff->isPayoutHeld());

        // 2. Affiliate mencoba menyisipkan payout_hold=0 lewat updatePayoutInfo -> tetap ditahan
        $this->actingAs($owner, 'customer')
            ->put(route('storefront.dashboard.affiliate.payout-info'), [
                'payout_channel' => 'BRI',
                'payout_account_number' => '1234567890',
                'payout_account_name' => 'Aff Security QA',
                'payout_hold' => 0,
            ])
            ->assertRedirect(route('storefront.dashboard.affiliate'));
        $this->assertTrue($aff->fresh()->isPayoutHeld());

        // 3. Guest & Customer tidak bisa akses endpoint admin resolve-hold
        $this->post(route('affiliates.resolve-hold', $aff), ['resolution_note' => 'Bypass guest'])
            ->assertRedirect('/admin/login');
        $this->actingAs($owner, 'customer')
            ->post(route('affiliates.resolve-hold', $aff), ['resolution_note' => 'Bypass member'])
            ->assertRedirect('/admin/login');
        $this->assertTrue($aff->fresh()->isPayoutHeld());

        // 4. Admin tanpa izin edit (viewer-only) diblokir oleh checkAccess:affiliates,edit
        $this->actingAs($viewerAdmin, 'web')
            ->post(route('affiliates.resolve-hold', $aff), ['resolution_note' => 'Bypass viewer admin'])
            ->assertStatus(302);
        $this->assertTrue($aff->fresh()->isPayoutHeld());

        // 5. Non-numeric affiliate ID -> 404
        $this->flushSession();
        $this->actingAs($admin, 'web')
            ->post('/admin/affiliates/not-a-number/resolve-hold', ['resolution_note' => 'Catatan valid'])
            ->assertNotFound();

        // 6. Admin berwenang dengan catatan kosong / terlalu pendek -> gagal validasi
        $this->flushSession();
        $res6 = $this->actingAs($admin, 'web')
            ->from(route('affiliates.index'))
            ->post(route('affiliates.resolve-hold', $aff), ['resolution_note' => 'ok']);
        $res6->assertRedirect(route('affiliates.index'))
            ->assertSessionHasErrors('resolution_note');
        $this->assertTrue($aff->fresh()->isPayoutHeld());
        $this->assertSame(0, AffiliateAuditLog::where('affiliate_id', $aff->id)->where('action', 'affiliate.payout_hold_resolved')->count());
    }
}
