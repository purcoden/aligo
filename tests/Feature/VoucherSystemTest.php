<?php

namespace Tests\Feature;

use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\Voucher\VoucherService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoucherSystemTest extends TestCase
{
    use RefreshDatabase;

    private VipService $service;
    private ManualTransferAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'digiflazz.fulfillment_enabled' => true,   // checkout dibuka HANYA di test ini
            'vouchers.ip_limit.allow_private' => true,  // IP uji 127.0.0.1 dianggap klien
            'client_ip.allow_private' => true,
        ]);
        Http::fake();

        $cat = ServiceCategory::create(['kind' => 'game', 'name' => 'GAME A', 'label' => 'GAME A', 'slug' => 'game-a', 'is_active' => true, 'sort_order' => 1, 'input_type' => 'game_id_zone']);
        $this->service = VipService::create([
            'kind' => 'game', 'provider' => 'digiflazz', 'service_category_id' => $cat->id, 'code' => 'G1', 'category' => 'GAME A', 'name' => '86 Diamonds',
            'price_basic' => 10000, 'price_premium' => 10000, 'price_special' => 10000, 'margin_type' => 'percent', 'margin_value' => 20, 'status' => 'available', 'is_active' => true,
        ]);   // modal 10.000, jual 12.000
        $this->account = ManualTransferAccount::create(['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT FAVOR', 'is_active' => true, 'sort_order' => 1]);
        PaymentSetting::current()->update(['va_cstore_active' => true, 'qris_active' => true]);
    }

    private function voucher(array $over = []): Voucher
    {
        return Voucher::create($over + ['code' => 'HEMAT10', 'name' => 'Uji', 'type' => 'percent', 'value' => 10, 'min_purchase' => 0, 'is_active' => true]);
    }

    private function checkout(array $over = [], array $server = [])
    {
        return $this->withServerVariables($server)->postJson('/checkout', $over + [
            'service_id' => $this->service->id, 'target' => '12345678', 'zone' => '1234', 'name' => 'Budi', 'email' => 'budi@example.com', 'phone' => '081374928154',
            'payment_group' => VipTransaction::GROUP_MANUAL_TRANSFER, 'payment_channel' => 'manual_transfer', 'manual_transfer_account_id' => $this->account->id,
            'voucher_code' => 'HEMAT10',
        ]);
    }

    private function check(array $over = [])
    {
        return $this->postJson('/voucher/check', $over + ['code' => 'HEMAT10', 'service_id' => $this->service->id, 'quantity' => 1, 'email' => 'budi@example.com']);
    }

    private function admin(array $perms = ['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1]): User
    {
        $role = Role::create(['name' => 'Administrator']);
        $moduleId = DB::table('modules')->where('slug', 'vouchers')->value('id')
            ?: DB::table('modules')->insertGetId(['name' => 'Voucher', 'slug' => 'vouchers', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'module_id' => $moduleId, 'created_at' => now(), 'updated_at' => now()] + $perms);

        return User::factory()->create(['role_id' => $role->id]);
    }

    // ------------------------------------------------------------ pratinjau (validasi + potongan + total)

    public function test_preview_shows_discount_and_final_price_before_confirmation(): void
    {
        $this->voucher();

        // Modal 10.000 -> ProgressivePricing 10.200; diskon 10% (1.020) dibatasi margin Rp200 -> 10.000
        $this->check()->assertOk()->assertJson(['valid' => true, 'code' => 'HEMAT10', 'discount' => 200, 'price_before' => 10200, 'price_after' => 10000]);
        $this->assertSame(0, VoucherRedemption::count());   // pratinjau tidak memakai voucher
    }

    public function test_preview_gives_clear_messages_for_every_invalid_case(): void
    {
        $this->check(['code' => 'TIDAKADA'])->assertOk()->assertJson(['valid' => false, 'message' => 'Kode voucher tidak ditemukan.']);

        $this->voucher(['code' => 'OFF', 'is_active' => false]);
        $this->check(['code' => 'OFF'])->assertJson(['valid' => false, 'message' => 'Voucher ini sedang tidak aktif.']);

        $this->voucher(['code' => 'EXP', 'expires_at' => now()->subMinute()]);
        $this->check(['code' => 'EXP'])->assertJson(['valid' => false, 'message' => 'Voucher sudah kedaluwarsa.']);

        $this->voucher(['code' => 'SOON', 'starts_at' => now()->addDay()]);
        $this->assertStringContainsString('belum berlaku', $this->check(['code' => 'SOON'])->json('message'));

        $this->voucher(['code' => 'MIN', 'min_purchase' => 50000]);
        $this->assertStringContainsString('Minimum pembelian Rp50.000', $this->check(['code' => 'MIN'])->json('message'));

        $full = $this->voucher(['code' => 'FULL', 'quota' => 1]);
        VoucherRedemption::create(['voucher_id' => $full->id, 'email' => 'x@x.com', 'active_email_key' => 'k1', 'original_amount' => 1, 'discount_amount' => 1, 'final_amount' => 1, 'redeemed_at' => now()]);
        $this->check(['code' => 'FULL'])->assertJson(['valid' => false, 'message' => 'Kuota voucher sudah habis.']);
    }

    public function test_max_discount_cap_and_never_below_cost(): void
    {
        // Gunakan modal 50.000 -> ProgressivePricing 51.500 (ruang margin 1.500) untuk uji cap 500 & batas modal
        $this->service->update(['price_basic' => 50000]);

        $this->voucher(['code' => 'CAP', 'value' => 50, 'max_discount' => 500]);
        $this->check(['code' => 'CAP'])->assertJson(['valid' => true, 'discount' => 500, 'price_after' => 51000]);

        $this->voucher(['code' => 'BIG', 'type' => 'fixed', 'value' => 9000]);   // jual 51.500, modal 50.000
        $this->check(['code' => 'BIG'])->assertJson(['valid' => true, 'discount' => 1500, 'price_after' => 50000]);   // dibatasi sampai modal

        DB::table('vip_services')->where('id', $this->service->id)->update(['sell_price' => 50000, 'margin_value' => 0]);   // jual = modal: tidak ada ruang
        $this->check(['code' => 'BIG'])->assertJson(['valid' => false]);
    }

    // ------------------------------------------------------------ checkout

    public function test_checkout_applies_voucher_and_stores_the_discounted_price_snapshot(): void
    {
        $this->voucher();

        $res = $this->checkout()->assertStatus(201);
        $t = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();

        $this->assertSame(10000, $t->sell_price);                          // harga tersimpan SESUDAH potongan (dibatasi modal)
        $this->assertSame(10000, $res->json('data.amount'));
        $this->assertSame(10000 + (int) $t->payment_fee, (int) $t->payment_amount - (int) ($t->payment_unique_code ?? 0));
        $this->assertSame('HEMAT10', data_get($t->meta, 'voucher.code'));
        $this->assertSame(10200, data_get($t->meta, 'voucher.original_price'));

        $r = VoucherRedemption::firstOrFail();
        $this->assertSame($t->id, $r->vip_transaction_id);
        $this->assertSame([200, 10200, 10000], [$r->discount_amount, $r->original_amount, $r->final_amount]);

        // Perubahan katalog sesudahnya tidak mengubah pesanan yang sudah ada.
        $this->service->update(['price_basic' => 15000]);
        $this->assertSame(10000, $t->fresh()->sell_price);
    }

    public function test_one_use_per_email_even_with_gmail_dot_and_plus_tricks(): void
    {
        $this->voucher();
        $this->checkout(['email' => 'budi.santoso@gmail.com'])->assertStatus(201);

        foreach (['budisantoso@gmail.com', 'Budi.Santoso+promo@GMAIL.com'] as $i => $email) {
            $this->checkout(['email' => $email], ['REMOTE_ADDR' => '203.0.113.' . (10 + $i)])
                ->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);
        }

        $this->assertSame(1, VipTransaction::count());      // pesanan yang ditolak tidak terbentuk
        $this->assertSame(1, VoucherRedemption::count());
    }

    public function test_one_use_per_ip_even_with_another_email(): void
    {
        $this->voucher();
        $this->checkout(['email' => 'a@example.com'], ['REMOTE_ADDR' => '203.0.113.50'])->assertStatus(201);

        $res = $this->checkout(['email' => 'b@example.com'], ['REMOTE_ADDR' => '203.0.113.50'])->assertStatus(422);
        $this->assertStringContainsString('koneksi internet', $res->json('errors.voucher_code.0'));

        $this->checkout(['email' => 'b@example.com'], ['REMOTE_ADDR' => '203.0.113.51'])->assertStatus(201);   // IP lain: boleh
        $this->assertSame(2, VoucherRedemption::count());
    }

    public function test_quota_is_enforced_at_checkout(): void
    {
        $this->voucher(['quota' => 1]);
        $this->checkout(['email' => 'a@example.com'], ['REMOTE_ADDR' => '203.0.113.60'])->assertStatus(201);

        $res = $this->checkout(['email' => 'b@example.com'], ['REMOTE_ADDR' => '203.0.113.61'])->assertStatus(422);
        $this->assertSame('Kuota voucher sudah habis.', $res->json('errors.voucher_code.0'));
    }

    public function test_expired_inactive_or_unknown_voucher_blocks_checkout_without_creating_an_order(): void
    {
        $this->voucher(['expires_at' => now()->subMinute()]);
        $this->checkout()->assertStatus(422)->assertJsonValidationErrors(['voucher_code']);

        Voucher::query()->update(['expires_at' => null, 'is_active' => false]);
        $this->checkout()->assertStatus(422);

        $this->checkout(['voucher_code' => 'NGAWUR'])->assertStatus(422);

        $this->assertSame(0, VipTransaction::count());
        $this->assertSame(0, VoucherRedemption::count());
    }

    public function test_client_cannot_forge_the_discount(): void
    {
        $this->voucher(['code' => 'MIN', 'min_purchase' => 99999]);

        // Field harga/potongan dari klien diabaikan; min pembelian tetap ditegakkan server.
        $this->checkout(['voucher_code' => 'MIN', 'discount' => 99999, 'sell_price' => 1, 'expected_price' => 1, 'final_amount' => 1])->assertStatus(422);
        $this->assertSame(0, VipTransaction::count());

        $this->voucher();
        $res = $this->checkout(['discount' => 99999, 'sell_price' => 1, 'amount' => 1])->assertStatus(201);
        $this->assertSame(10000, VipTransaction::where('reference', $res->json('data.reference'))->value('sell_price'));
    }

    public function test_voucher_applies_on_the_server_price_and_keeps_the_price_guard(): void
    {
        $this->voucher(['type' => 'fixed', 'value' => 500]);

        $this->check()->assertJson(['valid' => true, 'price_before' => 10200, 'price_after' => 10000]);

        $res = $this->checkout(['expected_price' => 10200])->assertStatus(201);
        $t = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();
        $this->assertSame(10000, $t->sell_price);

        // Harga yang dilihat pembeli sudah tidak sama dengan harga server: pesanan ditolak.
        $this->checkout(['expected_price' => 9500])->assertStatus(422);
    }

    // ------------------------------------------------------------ database constraint, pelepasan, privasi

    public function test_database_unique_constraints_reject_duplicates_even_if_app_checks_are_bypassed(): void
    {
        $v = $this->voucher();
        $row = fn (array $o) => $o + ['voucher_id' => $v->id, 'email' => 'a@x.com', 'original_amount' => 1, 'discount_amount' => 1, 'final_amount' => 1, 'redeemed_at' => now()];

        VoucherRedemption::create($row(['active_email_key' => 'E1', 'active_ip_key' => 'I1']));

        foreach ([['active_email_key' => 'E1', 'active_ip_key' => 'I2'], ['active_email_key' => 'E2', 'active_ip_key' => 'I1']] as $dup) {
            try {
                VoucherRedemption::create($row($dup));
                $this->fail('Constraint unik harus menolak');
            } catch (UniqueConstraintViolationException) {
            }
        }

        // Pemakaian yang dilepas (kunci NULL) tidak menghalangi pemakaian baru, dan boleh banyak.
        VoucherRedemption::create($row(['active_email_key' => null, 'active_ip_key' => null]));
        VoucherRedemption::create($row(['active_email_key' => null, 'active_ip_key' => null]));
        $this->assertSame(3, VoucherRedemption::count());
    }

    public function test_service_turns_a_lost_race_into_a_clear_message_via_the_unique_index(): void
    {
        $v = $this->voucher();
        $svc = app(VoucherService::class);
        $t1 = VipTransaction::create(['reference' => 'R1', 'vip_service_id' => $this->service->id, 'provider' => 'digiflazz', 'kind' => 'game', 'service_code' => 'G1', 'service_name' => 'x', 'target' => '1', 'quantity' => 1, 'cost_price' => 10000, 'sell_price' => 12000, 'status' => 'unpaid', 'payment_status' => 'unpaid']);
        $t2 = VipTransaction::create(['reference' => 'R2', 'vip_service_id' => $this->service->id, 'provider' => 'digiflazz', 'kind' => 'game', 'service_code' => 'G1', 'service_name' => 'x', 'target' => '1', 'quantity' => 1, 'cost_price' => 10000, 'sell_price' => 12000, 'status' => 'unpaid', 'payment_status' => 'unpaid']);

        $svc->redeem(['code' => 'HEMAT10', 'email' => 'same@example.com', 'ip' => '203.0.113.70'], $t1);

        $this->expectException(\App\Services\Voucher\VoucherException::class);
        $svc->redeem(['code' => 'hemat10 ', 'email' => 'SAME@example.com', 'ip' => '203.0.113.71'], $t2);
    }

    public function test_cancelled_expired_or_deleted_unpaid_order_releases_the_voucher_but_paid_order_keeps_it(): void
    {
        $this->voucher();
        $res = $this->checkout()->assertStatus(201);
        $t = VipTransaction::where('reference', $res->json('data.reference'))->firstOrFail();

        $t->update(['status' => VipTransaction::STATUS_CANCELED, 'payment_status' => VipTransaction::PAY_EXPIRED]);

        $r = VoucherRedemption::firstOrFail();
        $this->assertNotNull($r->released_at);
        $this->assertNull($r->active_email_key);
        $this->assertNull($r->active_ip_key);

        // Email/IP yang sama boleh memakai lagi setelah pemakaian dilepas.
        $res2 = $this->checkout()->assertStatus(201);
        $t2 = VipTransaction::where('reference', $res2->json('data.reference'))->firstOrFail();
        $this->assertSame(2, VoucherRedemption::count());
        $this->assertSame(1, VoucherRedemption::whereNull('released_at')->count());

        // Pesanan yang sudah dibayar tetap memegang voucher.
        $t2->update(['payment_status' => VipTransaction::PAY_PAID]);
        $this->assertSame(1, VoucherRedemption::whereNull('released_at')->count());

        $this->checkout()->assertStatus(422);   // tetap tidak bisa dipakai ulang

        // Hapus pesanan belum bayar: voucher dilepas.
        $t3 = VipTransaction::create(['reference' => 'R3', 'vip_service_id' => $this->service->id, 'provider' => 'digiflazz', 'kind' => 'game', 'service_code' => 'G1', 'service_name' => 'x', 'target' => '1', 'quantity' => 1, 'cost_price' => 10000, 'sell_price' => 12000, 'status' => 'unpaid', 'payment_status' => 'unpaid']);
        app(VoucherService::class)->redeem(['code' => 'HEMAT10', 'email' => 'other@example.com', 'ip' => '203.0.113.99'], $t3);
        $this->assertSame(2, VoucherRedemption::whereNull('released_at')->count());
        $t3->delete();
        $this->assertSame(1, VoucherRedemption::whereNull('released_at')->count());
    }

    public function test_privacy_no_raw_ip_is_stored_and_email_key_is_hashed(): void
    {
        $this->voucher();
        $this->checkout(['email' => 'privasi@example.com'], ['REMOTE_ADDR' => '203.0.113.123'])->assertStatus(201);

        $r = VoucherRedemption::firstOrFail();
        $dump = json_encode($r->getAttributes());

        $this->assertStringNotContainsString('203.0.113.123', $dump);          // IP mentah tidak tersimpan
        $this->assertSame('203.0.113.0', $r->ip_masked);                        // hanya versi dipotong
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $r->active_ip_key);
        $this->assertSame(hash('sha256', 'privasi@example.com'), $r->active_email_key);
        $this->assertSame('privasi@example.com', $r->email);
    }

    // ------------------------------------------------------------ admin

    public function test_admin_can_create_edit_toggle_delete_and_see_usage(): void
    {
        $admin = $this->admin();

        // Kode otomatis
        $this->actingAs($admin)->post('/admin/vouchers', ['type' => 'percent', 'value' => 15, 'min_purchase' => 5000, 'max_discount' => 3000, 'quota' => 10, 'is_active' => 1])->assertRedirect(route('vouchers.index'));
        $auto = Voucher::firstOrFail();
        $this->assertMatchesRegularExpression('/^FAV[A-Z0-9]{6}$/', $auto->code);
        $this->assertSame(1, $auto->is_active ? 1 : 0);

        // Kode manual (dinormalkan) + duplikat ditolak
        $this->actingAs($admin)->post('/admin/vouchers', ['code' => 'promo-baru', 'type' => 'fixed', 'value' => 2000, 'is_active' => 1])->assertRedirect();
        $this->assertNotNull(Voucher::where('code', 'PROMO-BARU')->first());
        $this->actingAs($admin)->post('/admin/vouchers', ['code' => 'PROMO-BARU', 'type' => 'fixed', 'value' => 1, 'is_active' => 1])->assertSessionHasErrors('code');

        // Validasi
        $this->actingAs($admin)->post('/admin/vouchers', ['type' => 'percent', 'value' => 150])->assertSessionHasErrors('value');
        $this->actingAs($admin)->post('/admin/vouchers', ['type' => 'fixed', 'value' => 100, 'starts_at' => '2026-12-10 10:00', 'expires_at' => '2026-12-01 10:00'])->assertSessionHasErrors('expires_at');

        // Edit + toggle
        $this->actingAs($admin)->put("/admin/vouchers/{$auto->id}", ['code' => $auto->code, 'type' => 'percent', 'value' => 20, 'quota' => 5, 'is_active' => 0])->assertRedirect();
        $this->assertSame(20, $auto->fresh()->value);
        $this->assertFalse($auto->fresh()->is_active);
        $this->actingAs($admin)->patch("/admin/vouchers/{$auto->id}/toggle")->assertRedirect();
        $this->assertTrue($auto->fresh()->is_active);

        // Penggunaan tampil di daftar pemakai
        $this->voucher();
        $this->checkout(['email' => 'pemakai@example.com', 'name' => 'Pemakai Uji'])->assertStatus(201);
        $v = Voucher::where('code', 'HEMAT10')->first();
        $this->actingAs($admin)->get('/admin/vouchers')->assertOk()->assertSee('HEMAT10')->assertSee('1 / ');
        $this->actingAs($admin)->get("/admin/vouchers/{$v->id}")->assertOk()->assertSee('pemakai@example.com')->assertSee('Pemakai Uji')->assertSee('127.0.0.0', false);   // IP dipotong, bukan IP mentah

        // Hapus = soft delete, riwayat tetap
        $this->actingAs($admin)->delete("/admin/vouchers/{$v->id}")->assertRedirect(route('vouchers.index'));
        $this->assertNull(Voucher::where('code', 'HEMAT10')->first());
        $this->assertSame(1, VoucherRedemption::count());
        $this->check()->assertJson(['valid' => false, 'message' => 'Kode voucher tidak ditemukan.']);
    }

    public function test_quota_cannot_be_lowered_below_active_usage_and_permissions_are_enforced(): void
    {
        $admin = $this->admin();
        $v = $this->voucher(['quota' => 5]);
        VoucherRedemption::create(['voucher_id' => $v->id, 'email' => 'a@x.com', 'active_email_key' => 'e1', 'original_amount' => 1, 'discount_amount' => 1, 'final_amount' => 1, 'redeemed_at' => now()]);
        VoucherRedemption::create(['voucher_id' => $v->id, 'email' => 'b@x.com', 'active_email_key' => 'e2', 'original_amount' => 1, 'discount_amount' => 1, 'final_amount' => 1, 'redeemed_at' => now()]);

        $this->actingAs($admin)->put("/admin/vouchers/{$v->id}", ['code' => 'HEMAT10', 'type' => 'percent', 'value' => 10, 'quota' => 1])->assertSessionHasErrors('quota');

        $viewer = $this->admin(['can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0]);
        $this->actingAs($viewer)->get('/admin/vouchers')->assertOk();
        $this->actingAs($viewer)->post('/admin/vouchers', ['type' => 'fixed', 'value' => 1])->assertRedirect(route('dashboard'));
        $this->actingAs($viewer)->delete("/admin/vouchers/{$v->id}")->assertRedirect(route('dashboard'));
        $this->assertNotNull(Voucher::find($v->id));

        \Illuminate\Support\Facades\Auth::logout();
        $this->get('/admin/vouchers')->assertRedirect('/admin/login');   // tamu
    }

    public function test_code_normalization_and_email_canonicalization(): void
    {
        $this->assertSame('ABC-12', VoucherService::normalizeCode(' abc-12 '));
        $this->assertSame('ab@gmail.com', VoucherService::canonicalEmail('A.B+x@Googlemail.com'));
        $this->assertSame('a.b@kantor.co.id', VoucherService::canonicalEmail('A.B+promo@kantor.co.id'));
    }

    public function test_voucher_never_unlocks_selling_when_fulfillment_is_closed(): void
    {
        config(['digiflazz.fulfillment_enabled' => false]);
        $this->voucher();

        $this->check()->assertOk();   // pratinjau boleh (hanya tampilan)
        $this->checkout()->assertStatus(422);   // checkout tetap terkunci
        $this->assertSame(0, VipTransaction::count());
        $this->assertSame(0, VoucherRedemption::count());
        Http::assertNothingSent();
    }
}
