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
use App\Models\VipTransaction;
use App\Services\Affiliate\AffiliateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AffiliateDeepAuditTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer(array $overrides = [], bool $verified = true): Customer
    {
        $customer = Customer::create(array_merge([
            'name' => 'Audit Customer',
            'username' => 'aud'.uniqid(),
            'email' => 'aud'.uniqid().'@gmail.com',
            'phone' => '62813'.random_int(10000000, 99999999),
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
        $role = Role::create(['name' => 'Audit Super Admin']);
        $module = Module::firstOrCreate(['slug' => 'customers'], ['name' => 'Customers']);
        RolePermission::create([
            'role_id' => $role->id,
            'module_id' => $module->id,
            'can_view' => true,
            'can_create' => true,
            'can_edit' => true,
            'can_delete' => true,
        ]);

        return User::create([
            'name' => 'Audit Admin',
            'email' => 'auditadmin'.uniqid().'@aligo.id',
            'password' => bcrypt('AdminPass123!'),
            'role_id' => $role->id,
        ]);
    }

    public function test_old_referral_link_and_stale_cookie_are_blocked_when_suspended_disabled_or_program_off(): void
    {
        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $owner = $this->makeCustomer(['email' => 'deep.owner@gmail.com']);
        $aff = $service->join($owner, true);

        // Active: link lama berfungsi dan menambah klik + set cookie
        $resActive = $this->get('/?ref='.$aff->referral_code);
        $resActive->assertCookie(AffiliateService::COOKIE_NAME, $aff->referral_code);
        $this->assertSame(1, $aff->fresh()->clicks_count);

        // Simulasikan pengunjung baru (bersihkan antrean cookie test client)
        $this->app->make('cookie')->flushQueuedCookies();

        // Suspended: klik tidak bertambah & cookie tidak di-set; cookie lama tidak boleh mengatribusikan
        $service->setAffiliateStatus($aff, Affiliate::STATUS_SUSPENDED, $admin, 'Investigasi');
        $resSusp = $this->get('/?ref='.$aff->referral_code);
        $resSusp->assertCookieMissing(AffiliateService::COOKIE_NAME);
        $this->assertSame(1, $aff->fresh()->clicks_count);

        $staleBuyer1 = $this->makeCustomer(['email' => 'stale1@gmail.com']);
        $this->assertFalse($service->attributeOnRegister($staleBuyer1, $aff->referral_code));
        $this->assertNull($staleBuyer1->fresh()->referred_by_affiliate_id);

        // Disabled: klik tidak bertambah & cookie tidak di-set; cookie lama tidak boleh mengatribusikan
        $this->app->make('cookie')->flushQueuedCookies();
        $service->setAffiliateStatus($aff->fresh(), Affiliate::STATUS_DISABLED, $admin, 'Ditutup permanen');
        $resDis = $this->get('/?ref='.$aff->referral_code);
        $resDis->assertCookieMissing(AffiliateService::COOKIE_NAME);
        $this->assertSame(1, $aff->fresh()->clicks_count);

        $staleBuyer2 = $this->makeCustomer(['email' => 'stale2@gmail.com']);
        $this->assertFalse($service->attributeOnRegister($staleBuyer2, $aff->referral_code));
        $this->assertNull($staleBuyer2->fresh()->referred_by_affiliate_id);

        // Reactivate affiliate, tapi matikan program secara global
        $this->app->make('cookie')->flushQueuedCookies();
        $service->setAffiliateStatus($aff->fresh(), Affiliate::STATUS_ACTIVE, $admin);
        $service->updateSettings([
            'is_enabled' => false,
            'commission_percent' => 20,
            'min_margin_rupiah' => 200,
            'clearance_hours' => 24,
            'min_withdrawal_rupiah' => 25000,
            'attribution_days' => 30,
        ], $admin);

        $resOff = $this->get('/?ref='.$aff->referral_code);
        $resOff->assertCookieMissing(AffiliateService::COOKIE_NAME);
        $this->assertSame(1, $aff->fresh()->clicks_count);

        $staleBuyer3 = $this->makeCustomer(['email' => 'stale3@gmail.com']);
        $this->assertFalse($service->attributeOnRegister($staleBuyer3, $aff->referral_code));
    }

    public function test_only_paid_and_success_transactions_generate_commission_across_full_lifecycle_matrix(): void
    {
        $service = app(AffiliateService::class);
        $owner = $this->makeCustomer(['email' => 'matrix.owner@gmail.com']);
        $aff = $service->join($owner, true);
        $buyer = $this->makeCustomer(['email' => 'matrix.buyer@gmail.com']);
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $invalidStates = [
            [VipTransaction::PAY_UNPAID, VipTransaction::STATUS_WAITING],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_WAITING],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_PROCESSING],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_ERROR],
            [VipTransaction::PAY_PAID, VipTransaction::STATUS_CANCELED],
            [VipTransaction::PAY_REFUND, VipTransaction::STATUS_SUCCESS],
            [VipTransaction::PAY_EXPIRED, VipTransaction::STATUS_CANCELED],
            [VipTransaction::PAY_FAILED, VipTransaction::STATUS_ERROR],
        ];

        foreach ($invalidStates as $idx => [$payStatus, $trxStatus]) {
            $tx = VipTransaction::create([
                'reference' => 'TRX-MAT-INV-'.$idx,
                'kind' => 'game',
                'service_code' => 'ML100',
                'service_name' => 'ML 100 DM',
                'target' => '123456',
                'customer_id' => $buyer->id,
                'affiliate_id' => $aff->id,
                'cost_price' => 10000,
                'sell_price' => 20000,
                'payment_status' => $payStatus,
                'status' => $trxStatus,
            ]);

            $this->assertNull(
                $service->processCommissionForTransaction($tx),
                "Expected no commission for {$payStatus} / {$trxStatus}"
            );
        }

        // Hanya PAID + SUCCESS yang menghasilkan komisi, dan idempoten saat dipanggil ulang
        $validTx = VipTransaction::create([
            'reference' => 'TRX-MAT-OK',
            'kind' => 'game',
            'service_code' => 'ML100',
            'service_name' => 'ML 100 DM',
            'target' => '123456',
            'customer_id' => $buyer->id,
            'affiliate_id' => $aff->id,
            'cost_price' => 10000,
            'sell_price' => 10333, // margin 333 -> 20% = 66.6 -> floor = 66
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        $c1 = $service->processCommissionForTransaction($validTx);
        $c2 = $service->processCommissionForTransaction($validTx);

        $this->assertNotNull($c1);
        $this->assertSame($c1->id, $c2?->id);
        $this->assertSame(66, $c1->amount); // pembulatan integer presisi floor()
        $this->assertSame(1, AffiliateCommission::where('vip_transaction_id', $validTx->id)->count());
    }

    public function test_withdrawal_locks_balance_prevents_double_deduction_and_restores_on_reject_with_full_audit_trail(): void
    {
        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $owner = $this->makeCustomer(['email' => 'wd.owner@gmail.com']);
        $aff = $service->join($owner, true);
        $service->updatePayoutInfo($aff, [
            'payout_channel' => 'DANA',
            'payout_account_number' => '081234567890',
            'payout_account_name' => 'Owner WD',
        ]);

        $buyer = $this->makeCustomer(['email' => 'wd.buyer@gmail.com']);
        $service->attributeOnRegister($buyer, $aff->referral_code);

        $tx = VipTransaction::create([
            'reference' => 'TRX-WD-LOCK',
            'kind' => 'game',
            'service_code' => 'ML1000',
            'service_name' => 'ML 1000 DM',
            'target' => '123456',
            'customer_id' => $buyer->id,
            'affiliate_id' => $aff->id,
            'cost_price' => 100000,
            'sell_price' => 250000, // margin 150.000 -> komisi 30.000
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
        ]);

        $comm = $service->processCommissionForTransaction($tx);
        $comm->forceFill(['available_at' => now()->subHour()])->save();

        // Pengajuan pertama 25.000 mengunci saldo -> sisa available 5.000
        $p1 = $service->requestPayout($aff->fresh(), 25000);
        $b1 = $service->balances($aff->fresh());
        $this->assertSame(5000, $b1['available_balance']);
        $this->assertSame(25000, $b1['pending_payouts']);

        // Pengajuan kedua 25.000 saat pertama masih pending wajib ditolak (no double deduction)
        $blocked = false;
        try {
            $service->requestPayout($aff->fresh(), 25000);
        } catch (RuntimeException) {
            $blocked = true;
        }
        $this->assertTrue($blocked);

        // Admin reject -> saldo kembali penuh 30.000 + audit trail lengkap
        $service->rejectPayout($p1, $admin, 'Nomor e-wallet salah');
        $b2 = $service->balances($aff->fresh());
        $this->assertSame(30000, $b2['available_balance']);
        $this->assertSame(0, $b2['pending_payouts']);

        $rejectLog = AffiliateAuditLog::where('action', 'payout.rejected')->latest('id')->first();
        $this->assertNotNull($rejectLog);
        $this->assertSame('admin', $rejectLog->actor_type);
        $this->assertSame($admin->id, $rejectLog->actor_id);
        $this->assertNotNull($rejectLog->created_at);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $rejectLog->meta['old_status']);
        $this->assertSame(AffiliatePayout::STATUS_REJECTED, $rejectLog->meta['new_status']);
        $this->assertSame('Nomor e-wallet salah', $rejectLog->meta['reason']);

        // Pengajuan baru setelah reject berhasil & di-approve + audit trail lengkap
        $p2 = $service->requestPayout($aff->fresh(), 25000);
        $service->approvePayout($p2, $admin, 'TRF-DANA-999', 'Transfer sukses');
        $b3 = $service->balances($aff->fresh());
        $this->assertSame(5000, $b3['available_balance']);
        $this->assertSame(25000, $b3['withdrawn_total']);

        $approveLog = AffiliateAuditLog::where('action', 'payout.approved')->latest('id')->first();
        $this->assertNotNull($approveLog);
        $this->assertSame($admin->id, $approveLog->actor_id);
        $this->assertSame(AffiliatePayout::STATUS_PENDING, $approveLog->meta['old_status']);
        $this->assertSame(AffiliatePayout::STATUS_APPROVED, $approveLog->meta['new_status']);
        $this->assertSame('TRF-DANA-999', $approveLog->meta['payment_reference']);

        // Audit trail perubahan status lengkap (admin, timestamp, old_status, new_status, reason)
        $service->setAffiliateStatus($aff->fresh(), Affiliate::STATUS_SUSPENDED, $admin, 'Audit rutin');
        $statusLog = AffiliateAuditLog::where('action', 'affiliate.status_changed')->latest('id')->first();
        $this->assertNotNull($statusLog);
        $this->assertSame('admin', $statusLog->actor_type);
        $this->assertSame($admin->id, $statusLog->actor_id);
        $this->assertNotNull($statusLog->created_at);
        $this->assertSame(Affiliate::STATUS_ACTIVE, $statusLog->meta['old_status']);
        $this->assertSame(Affiliate::STATUS_SUSPENDED, $statusLog->meta['new_status']);
        $this->assertSame('Audit rutin', $statusLog->meta['reason']);
    }

    public function test_direct_http_endpoint_bypass_attempts_by_suspended_and_disabled_affiliates_are_blocked(): void
    {
        $service = app(AffiliateService::class);
        $admin = $this->makeAdmin();
        $owner = $this->makeCustomer(['email' => 'bypass.owner@gmail.com']);
        $aff = $service->join($owner, true);
        $service->updatePayoutInfo($aff, [
            'payout_channel' => 'BCA',
            'payout_account_number' => '1111111111',
            'payout_account_name' => 'Original Name',
        ]);

        // Suspend akun
        $service->setAffiliateStatus($aff, Affiliate::STATUS_SUSPENDED, $admin, 'Suspended');

        // Direct POST /dashboard/affiliate/join
        $this->actingAs($owner, 'customer')
            ->post(route('storefront.dashboard.affiliate.join'), ['accept_terms' => '1'])
            ->assertSessionHas('error');
        $this->assertSame(Affiliate::STATUS_SUSPENDED, $aff->fresh()->status);

        // Direct PUT /dashboard/affiliate/payout-info
        $this->actingAs($owner, 'customer')
            ->put(route('storefront.dashboard.affiliate.payout-info'), [
                'payout_channel' => 'BRI',
                'payout_account_number' => '9999999999',
                'payout_account_name' => 'Hacker Name',
            ])
            ->assertSessionHas('error');
        $this->assertSame('1111111111', $aff->fresh()->payout_account_number);

        // Direct POST /dashboard/affiliate/payout
        $this->actingAs($owner, 'customer')
            ->post(route('storefront.dashboard.affiliate.payout'), ['amount' => 25000])
            ->assertSessionHas('error');
        $this->assertSame(0, AffiliatePayout::where('affiliate_id', $aff->id)->count());

        // Disable akun & ulangi direct bypass
        $service->setAffiliateStatus($aff->fresh(), Affiliate::STATUS_DISABLED, $admin, 'Disabled');

        $this->actingAs($owner, 'customer')
            ->put(route('storefront.dashboard.affiliate.payout-info'), [
                'payout_channel' => 'BRI',
                'payout_account_number' => '8888888888',
                'payout_account_name' => 'Hacker Name',
            ])
            ->assertSessionHas('error');
        $this->assertSame('1111111111', $aff->fresh()->payout_account_number);

        $this->actingAs($owner, 'customer')
            ->post(route('storefront.dashboard.affiliate.payout'), ['amount' => 25000])
            ->assertSessionHas('error');
        $this->assertSame(0, AffiliatePayout::where('affiliate_id', $aff->id)->count());
    }
}
