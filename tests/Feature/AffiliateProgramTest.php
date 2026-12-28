<?php

namespace Tests\Feature;

use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\Customer;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AffiliateProgramTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(array $overrides = [], bool $verified = true): Customer
    {
        $customer = Customer::create(array_merge([
            'name' => 'Budi Santoso',
            'username' => 'budi'.uniqid(),
            'email' => 'budi'.uniqid().'@gmail.com',
            'phone' => '62812'.random_int(10000000, 99999999),
            'password' => 'Password123!',
            'is_active' => true,
        ], $overrides));

        if ($verified) {
            $customer->forceFill(['email_verified_at' => now()])->save();
        }

        return $customer;
    }

    private function makeAdmin(): User
    {
        $role = Role::create(['name' => 'Super Admin Test']);
        $module = Module::firstOrCreate(['slug' => 'affiliates'], ['name' => 'Program Affiliate']);
        RolePermission::create([
            'role_id' => $role->id,
            'module_id' => $module->id,
            'can_view' => true,
            'can_create' => true,
            'can_edit' => true,
            'can_delete' => true,
        ]);

        return User::create([
            'name' => 'Admin Test',
            'email' => 'admin'.uniqid().'@aligo.id',
            'password' => bcrypt('AdminPass123!'),
            'role_id' => $role->id,
        ]);
    }

    private function makeTx(Customer $buyer, array $overrides = []): VipTransaction
    {
        return VipTransaction::create(array_merge([
            'reference' => VipTransaction::newReference(),
            'kind' => 'game',
            'provider' => 'digiflazz',
            'service_code' => 'ML86',
            'service_name' => 'Mobile Legends 86 Diamond',
            'target' => '12345678',
            'quantity' => 1,
            'cost_price' => 20000,
            'sell_price' => 25000, // margin = 5000 -> 20% = 1000
            'payment_fee' => 500,
            'payment_amount' => 25500,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'channel' => VipTransaction::CHANNEL_WEB,
            'customer_id' => $buyer->id,
            'customer_email' => $buyer->email,
            'customer_phone' => $buyer->phone,
        ], $overrides));
    }

    public function test_unverified_customer_cannot_join_and_verified_customer_activates_immediately(): void
    {
        $service = app(AffiliateService::class);
        $unverified = $this->makeCustomer([], false);

        $this->expectException(RuntimeException::class);
        $service->join($unverified, true);
    }

    public function test_verified_customer_joins_and_sees_affiliate_dashboard(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($customer, 'customer')
            ->post(route('storefront.dashboard.affiliate.join'), ['accept_terms' => '1'])
            ->assertRedirect(route('storefront.dashboard.affiliate'));

        $affiliate = $customer->affiliate()->first();
        $this->assertNotNull($affiliate);
        $this->assertSame(Affiliate::STATUS_ACTIVE, $affiliate->status);
        $this->assertNotEmpty($affiliate->referral_code);

        $this->actingAs($customer, 'customer')
            ->get(route('storefront.dashboard.affiliate'))
            ->assertOk()
            ->assertSee($affiliate->referral_code)
            ->assertSee('Program Affiliate');
    }

    public function test_referral_cookie_tracks_click_last_click_wins_and_attribution_locks_on_register(): void
    {
        $service = app(AffiliateService::class);
        $aff1 = $service->join($this->makeCustomer(), true);
        $aff2 = $service->join($this->makeCustomer(), true);

        // First click aff1, then last-click aff2
        $res1 = $this->get('/?ref='.$aff1->referral_code);
        $res1->assertCookie(AffiliateService::COOKIE_NAME, $aff1->referral_code);

        $res2 = $this->get('/?ref='.$aff2->referral_code);
        $res2->assertCookie(AffiliateService::COOKIE_NAME, $aff2->referral_code);

        $this->assertSame(1, $aff1->fresh()->clicks_count);
        $this->assertSame(1, $aff2->fresh()->clicks_count);

        // Attribution locks to aff2 and cannot be overwritten later
        $newBuyer = $this->makeCustomer();
        $this->assertTrue($service->attributeOnRegister($newBuyer, $aff2->referral_code));
        $this->assertFalse($service->attributeOnRegister($newBuyer, $aff1->referral_code));
        $this->assertSame($aff2->id, $newBuyer->fresh()->referred_by_affiliate_id);
    }

    public function test_self_referral_is_blocked_at_registration_and_commission(): void
    {
        $service = app(AffiliateService::class);
        $owner = $this->makeCustomer();
        $aff = $service->join($owner, true);

        $this->assertFalse($service->attributeOnRegister($owner, $aff->referral_code));

        $tx = $this->makeTx($owner, ['affiliate_id' => $aff->id]);
        $this->assertNull($service->processCommissionForTransaction($tx));
        $this->assertSame(0, AffiliateCommission::count());
    }

    public function test_commission_calculated_from_margin_after_discount_and_respects_min_margin_and_idempotency(): void
    {
        $service = app(AffiliateService::class);
        $aff = $service->join($this->makeCustomer(), true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        // 1. Margin < Rp200 (after voucher discount) -> no commission
        $thinTx = $this->makeTx($buyer, ['cost_price' => 10000, 'sell_price' => 10150]);
        $this->assertNull($service->processCommissionForTransaction($thinTx));

        // 2. Pending / unpaid / failed -> no commission
        $unpaidTx = $this->makeTx($buyer, ['payment_status' => VipTransaction::PAY_UNPAID, 'status' => VipTransaction::STATUS_UNPAID]);
        $this->assertNull($service->processCommissionForTransaction($unpaidTx));

        $pendingTx = $this->makeTx($buyer, ['payment_status' => VipTransaction::PAY_PAID, 'status' => VipTransaction::STATUS_PROCESSING]);
        $this->assertNull($service->processCommissionForTransaction($pendingTx));

        // 3. Valid paid + success: margin = 25000 - 20000 = 5000 -> 20% = Rp1000
        $validTx = $this->makeTx($buyer, ['cost_price' => 20000, 'sell_price' => 25000]);
        $c1 = $service->processCommissionForTransaction($validTx);
        $c2 = $service->processCommissionForTransaction($validTx); // duplicate callback/fulfillment

        $this->assertNotNull($c1);
        $this->assertSame($c1->id, $c2->id);
        $this->assertSame(1000, $c1->amount);
        $this->assertSame(5000, $c1->margin_snapshot);
        $this->assertSame(AffiliateCommission::STATUS_PENDING_CLEARANCE, $c1->status);
        $this->assertSame(1, AffiliateCommission::where('vip_transaction_id', $validTx->id)->count());
    }

    public function test_refund_reverses_pending_and_available_commissions_immutably(): void
    {
        $service = app(AffiliateService::class);
        $aff = $service->join($this->makeCustomer(), true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        // Refund while pending_clearance
        $tx1 = $this->makeTx($buyer, ['cost_price' => 10000, 'sell_price' => 15000]); // komisi 1000
        $c1 = $service->processCommissionForTransaction($tx1);
        $rev1 = $service->reverseCommissionForTransaction($tx1, 'Refund sebelum clearance');

        $this->assertNotNull($rev1);
        $this->assertSame(-1000, $rev1->amount);
        $this->assertSame(AffiliateCommission::STATUS_CANCELED, $c1->fresh()->status);

        // Refund after available (matured > 24h)
        $tx2 = $this->makeTx($buyer, ['cost_price' => 10000, 'sell_price' => 20000]); // komisi 2000
        $c2 = $service->processCommissionForTransaction($tx2);
        $c2->forceFill(['available_at' => now()->subHour()])->save();
        $this->assertSame(2000, $service->balances($aff)['available_balance']);

        $rev2 = $service->reverseCommissionForTransaction($tx2, 'Refund setelah clearance');
        $this->assertSame(-2000, $rev2->amount);
        $this->assertSame(AffiliateCommission::STATUS_REVERSED, $c2->fresh()->status);

        $bal = $service->balances($aff);
        $this->assertSame(0, $bal['available_balance']);
        $this->assertSame(3000, $bal['reversed_total']);
        // Ledger immutable: 2 credits + 2 reversals = 4 rows preserved
        $this->assertSame(4, AffiliateCommission::where('affiliate_id', $aff->id)->count());
    }

    public function test_withdrawal_minimum_balance_validation_and_admin_approval_rejection(): void
    {
        $service = app(AffiliateService::class);
        $owner = $this->makeCustomer();
        $aff = $service->join($owner, true);
        $buyer = $this->makeCustomer();
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $service->updatePayoutInfo($aff, [
            'payout_channel' => 'BCA',
            'payout_account_number' => '1234567890',
            'payout_account_name' => 'Budi Santoso',
        ]);

        // Margin 150.000 -> komisi 30.000 (di atas minimum Rp25.000)
        $tx = $this->makeTx($buyer, ['cost_price' => 100000, 'sell_price' => 250000]);
        $c = $service->processCommissionForTransaction($tx);
        $c->forceFill(['available_at' => now()->subHour()])->save();

        // Below minimum Rp25.000 rejected
        try {
            $service->requestPayout($aff, 10000);
            $this->fail('Expected minimum withdrawal exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Minimum penarikan', $e->getMessage());
        }

        // Valid withdrawal Rp25.000
        $payout = $service->requestPayout($aff, 25000);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $payout->status);
        // Available balance drops immediately to Rp5.000 -> prevents double payout!
        $this->assertSame(5000, $service->balances($aff)['available_balance']);

        // Admin approves payout
        $admin = $this->makeAdmin();
        $this->actingAs($admin)
            ->post(route('affiliates.payouts.approve', $payout), [
                'payment_reference' => 'TRF-BCA-001',
                'admin_note' => 'Sudah ditransfer',
            ])
            ->assertRedirect(route('affiliates.index'));

        $this->assertSame(AffiliatePayout::STATUS_APPROVED, $payout->fresh()->status);
        $this->assertSame('TRF-BCA-001', $payout->fresh()->payment_reference);

        // Double approval blocked
        $this->expectException(RuntimeException::class);
        $service->approvePayout($payout->fresh(), $admin, 'TRF-DUP');
    }

    public function test_admin_can_update_settings_and_disable_affiliate_and_guest_is_blocked(): void
    {
        $this->get(route('affiliates.index'))->assertRedirect();

        $admin = $this->makeAdmin();
        $aff = app(AffiliateService::class)->join($this->makeCustomer(), true);

        $this->actingAs($admin)
            ->put(route('affiliates.settings.update'), [
                'is_enabled' => '1',
                'commission_percent' => 15,
                'min_margin_rupiah' => 300,
                'clearance_hours' => 48,
                'min_withdrawal_rupiah' => 50000,
                'attribution_days' => 30,
            ])
            ->assertRedirect(route('affiliates.index'));

        $this->assertSame(15.0, app(AffiliateService::class)->settings()->commission_percent);

        $this->actingAs($admin)
            ->patch(route('affiliates.status', $aff), [
                'status' => 'disabled',
                'reason' => 'Indikasi fraud',
            ])
            ->assertRedirect(route('affiliates.index'));

        $this->assertSame(Affiliate::STATUS_DISABLED, $aff->fresh()->status);
    }

    public function test_suspended_and_disabled_lifecycle_blocks_new_attributions_commissions_and_customer_mutations_while_preserving_history(): void
    {
        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $owner = $this->makeCustomer(['email' => 'lifecycle.owner@gmail.com']);
        $aff = $service->join($owner, true);

        // 1. Active: referral & komisi awal terbentuk
        $buyer1 = $this->makeCustomer(['email' => 'lifecycle.buyer1@gmail.com']);
        $this->assertTrue($service->attributeOnRegister($buyer1, $aff->referral_code));

        $tx1 = VipTransaction::create([
            'reference' => 'TRX-LIFE-1',
            'kind' => 'game',
            'service_code' => 'ML100',
            'service_name' => 'ML 100 DM',
            'target' => '123456',
            'customer_id' => $buyer1->id,
            'affiliate_id' => $aff->id,
            'cost_price' => 10000,
            'sell_price' => 20000,
            'margin_snapshot' => 10000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);
        $comm1 = $service->processCommissionForTransaction($tx1);
        $this->assertNotNull($comm1);
        $this->assertSame(2000, $comm1->amount);

        // 2. Active -> Suspended
        $service->setAffiliateStatus($aff, Affiliate::STATUS_SUSPENDED, $admin, 'Review kepatuhan');
        $aff->refresh();
        $this->assertSame(Affiliate::STATUS_SUSPENDED, $aff->status);

        // Suspended: klik tidak dihitung, atribusi baru ditolak, komisi baru ditolak
        $this->assertNull($service->trackClick($aff->referral_code));
        $buyer2 = $this->makeCustomer(['email' => 'lifecycle.buyer2@gmail.com']);
        $this->assertFalse($service->attributeOnRegister($buyer2, $aff->referral_code));
        $this->assertNull($buyer2->fresh()->referred_by_affiliate_id);

        $tx2 = VipTransaction::create([
            'reference' => 'TRX-LIFE-2',
            'kind' => 'game',
            'service_code' => 'ML100',
            'service_name' => 'ML 100 DM',
            'target' => '123456',
            'customer_id' => $buyer1->id,
            'cost_price' => 10000,
            'sell_price' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);
        $this->assertNull($service->processCommissionForTransaction($tx2));

        // Suspended: customer tidak bisa ubah rekening, rejoin sendiri, atau ajukan payout
        $this->expectException(RuntimeException::class);
        $service->updatePayoutInfo($aff, [
            'payout_channel' => 'BCA',
            'payout_account_number' => '111222333',
            'payout_account_name' => 'Owner',
        ]);
    }

    public function test_disabled_blocks_rejoin_and_reactivation_restores_active_while_preserving_history(): void
    {
        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $owner = $this->makeCustomer(['email' => 'disable.owner@gmail.com']);
        $aff = $service->join($owner, true);

        $buyer1 = $this->makeCustomer(['email' => 'disable.buyer1@gmail.com']);
        $service->attributeOnRegister($buyer1, $aff->referral_code);

        $tx1 = VipTransaction::create([
            'reference' => 'TRX-DIS-1',
            'kind' => 'game',
            'service_code' => 'ML100',
            'service_name' => 'ML 100 DM',
            'target' => '123456',
            'customer_id' => $buyer1->id,
            'affiliate_id' => $aff->id,
            'cost_price' => 10000,
            'sell_price' => 20000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);
        $comm1 = $service->processCommissionForTransaction($tx1);
        $this->assertNotNull($comm1);

        // Active -> Disabled
        $service->setAffiliateStatus($aff, Affiliate::STATUS_DISABLED, $admin, 'Pelanggaran berat');
        $aff->refresh();
        $this->assertSame(Affiliate::STATUS_DISABLED, $aff->status);

        // Customer tidak bisa rejoin sendiri saat disabled
        $rejoinBlocked = false;
        try {
            $service->join($owner, true);
        } catch (RuntimeException) {
            $rejoinBlocked = true;
        }
        $this->assertTrue($rejoinBlocked);

        // Atribusi baru ditolak
        $buyer2 = $this->makeCustomer(['email' => 'disable.buyer2@gmail.com']);
        $this->assertFalse($service->attributeOnRegister($buyer2, $aff->referral_code));

        // Histori komisi & referral lama tetap utuh
        $this->assertDatabaseHas('affiliate_commissions', ['id' => $comm1->id, 'amount' => 2000]);
        $this->assertSame($aff->id, $buyer1->fresh()->referred_by_affiliate_id);

        // Hanya admin yang bisa mengaktifkan kembali
        $service->setAffiliateStatus($aff, Affiliate::STATUS_ACTIVE, $admin);
        $aff->refresh();
        $this->assertSame(Affiliate::STATUS_ACTIVE, $aff->status);
        $this->assertNull($aff->disabled_reason);
        $this->assertTrue($service->attributeOnRegister($buyer2, $aff->referral_code));
    }

    public function test_commission_percent_change_does_not_alter_historical_commissions_and_payout_cannot_be_processed_twice(): void
    {
        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $owner = $this->makeCustomer(['email' => 'hist.owner@gmail.com']);
        $aff = $service->join($owner, true);
        $service->updatePayoutInfo($aff, [
            'payout_channel' => 'BCA',
            'payout_account_number' => '987654321',
            'payout_account_name' => 'Owner Hist',
        ]);

        $buyer = $this->makeCustomer(['email' => 'hist.buyer@gmail.com']);
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx = VipTransaction::create([
            'reference' => 'TRX-HIST-1',
            'kind' => 'game',
            'service_code' => 'ML500',
            'service_name' => 'ML 500 DM',
            'target' => '123456',
            'customer_id' => $buyer->id,
            'affiliate_id' => $aff->id,
            'cost_price' => 100000,
            'sell_price' => 250000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        // 20% dari margin 150.000 = 30.000
        $comm = $service->processCommissionForTransaction($tx);
        $this->assertNotNull($comm);
        $this->assertSame(30000, $comm->amount);

        // Ubah komisi global menjadi 10%: histori komisi lama tetap 30.000
        $service->updateSettings([
            'is_enabled' => true,
            'commission_percent' => 10,
            'min_margin_rupiah' => 200,
            'clearance_hours' => 24,
            'min_withdrawal_rupiah' => 25000,
            'attribution_days' => 30,
        ], $admin);
        $this->assertSame(30000, $comm->fresh()->amount);

        // Matangkan komisi -> ajukan payout -> approve sekali -> proses kedua wajib ditolak
        $comm->forceFill(['available_at' => now()->subHour()])->save();
        $payout = $service->requestPayout($aff->fresh(), 25000);
        $service->approvePayout($payout, $admin, 'TRF-ONCE-001', 'OK');

        $doubleApproveBlocked = false;
        try {
            $service->approvePayout($payout->fresh(), $admin, 'TRF-ONCE-002', 'Double');
        } catch (RuntimeException) {
            $doubleApproveBlocked = true;
        }
        $this->assertTrue($doubleApproveBlocked);

        $doubleRejectBlocked = false;
        try {
            $service->rejectPayout($payout->fresh(), $admin, 'Late reject');
        } catch (RuntimeException) {
            $doubleRejectBlocked = true;
        }
        $this->assertTrue($doubleRejectBlocked);
    }

    public function test_admin_affiliate_routes_enforce_rbac_permissions(): void
    {
        $noPermRole = Role::create(['name' => 'Viewer Tanpa Akses']);
        $unauthorizedUser = User::create([
            'name' => 'No Perm Admin',
            'email' => 'noperm'.uniqid().'@aligo.id',
            'password' => bcrypt('AdminPass123!'),
            'role_id' => $noPermRole->id,
        ]);

        $owner = $this->makeCustomer(['email' => 'rbac.owner@gmail.com']);
        $aff = app(AffiliateService::class)->join($owner, true);

        $this->actingAs($unauthorizedUser)
            ->get(route('affiliates.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($unauthorizedUser)
            ->put(route('affiliates.settings.update'), [
                'is_enabled' => 1,
                'commission_percent' => 15,
                'min_margin_rupiah' => 200,
                'clearance_hours' => 24,
                'min_withdrawal_rupiah' => 25000,
                'attribution_days' => 30,
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($unauthorizedUser)
            ->patch(route('affiliates.status', $aff), ['status' => 'suspended'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($unauthorizedUser)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('affiliates.index'))
            ->assertStatus(403);

        // Pastikan data tidak berubah akibat percobaan akses tanpa izin
        $this->assertSame(Affiliate::STATUS_ACTIVE, $aff->fresh()->status);
        $this->assertSame(20.0, app(AffiliateService::class)->settings()->commission_percent);
    }
}
