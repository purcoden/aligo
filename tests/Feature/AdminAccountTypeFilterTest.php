<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\VipTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAccountTypeFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Administrator',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['transactions', 'customers'] as $slug) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => ucfirst($slug),
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('role_permissions')->insert([
                'role_id' => $roleId,
                'module_id' => $moduleId,
                'can_view' => true,
                'can_create' => true,
                'can_edit' => true,
                'can_delete' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->admin = User::factory()->create(['role_id' => $roleId]);
    }

    private function seedTransactions(): array
    {
        $reg = Customer::create([
            'name' => 'Budi Terdaftar',
            'username' => 'buditerdaftar',
            'email' => 'budi@example.com',
            'phone' => '6281234567890',
            'password' => 'password123',
            'is_active' => true,
        ]);

        $deletedCust = Customer::create([
            'name' => 'Akun Dihapus',
            'username' => 'akundihapus',
            'email' => 'deleted@example.com',
            'phone' => '6281234567899',
            'password' => 'password123',
            'is_active' => false,
        ]);
        $deletedCust->delete();

        $base = [
            'kind' => 'game',
            'service_code' => 'ML86',
            'service_name' => 'Mobile Legends 86',
            'data_no' => '12345|123',
            'target' => '12345',
            'quantity' => 1,
            'cost_price' => 10000,
            'payment_fee' => 500,
            'payment_amount' => 15500,
            'channel' => VipTransaction::CHANNEL_WEB,
        ];

        $tReg1 = VipTransaction::create($base + [
            'reference' => 'ALG-REG-001',
            'customer_id' => $reg->id,
            'customer_name' => $reg->name,
            'customer_email' => $reg->email,
            'customer_phone' => $reg->phone,
            'sell_price' => 15000,
            'status' => VipTransaction::STATUS_SUCCESS,
            'payment_status' => VipTransaction::PAY_PAID,
            'payment_group' => VipTransaction::GROUP_QRIS,
        ]);
        DB::table('vip_transactions')->where('id', $tReg1->id)->update(['created_at' => '2026-12-20 10:00:00']);

        $tReg2 = VipTransaction::create($base + [
            'reference' => 'ALG-REG-002',
            'customer_id' => $reg->id,
            'customer_name' => $reg->name,
            'customer_email' => $reg->email,
            'customer_phone' => $reg->phone,
            'sell_price' => 25000,
            'status' => VipTransaction::STATUS_UNPAID,
            'payment_status' => VipTransaction::PAY_UNPAID,
            'payment_group' => VipTransaction::GROUP_VIRTUAL_ACCOUNT,
        ]);
        DB::table('vip_transactions')->where('id', $tReg2->id)->update(['created_at' => '2026-12-25 10:00:00']);

        $tGuest1 = VipTransaction::create($base + [
            'reference' => 'ALG-GUEST-001',
            'customer_id' => null,
            'customer_name' => 'Siti Tamu',
            'customer_email' => 'siti@example.com',
            'customer_phone' => '6281399998888',
            'sell_price' => 12000,
            'status' => VipTransaction::STATUS_SUCCESS,
            'payment_status' => VipTransaction::PAY_PAID,
            'payment_group' => VipTransaction::GROUP_QRIS,
        ]);
        DB::table('vip_transactions')->where('id', $tGuest1->id)->update(['created_at' => '2026-12-20 12:00:00']);

        $tGuest2 = VipTransaction::create($base + [
            'reference' => 'ALG-GUEST-002',
            'customer_id' => null,
            'customer_name' => 'Andi Tamu',
            'customer_email' => 'andi@example.com',
            'customer_phone' => '6281399997777',
            'sell_price' => 30000,
            'status' => VipTransaction::STATUS_CANCELED,
            'payment_status' => VipTransaction::PAY_EXPIRED,
            'payment_group' => VipTransaction::GROUP_EWALLET,
        ]);
        DB::table('vip_transactions')->where('id', $tGuest2->id)->update(['created_at' => '2026-12-26 12:00:00']);

        $tDeletedOwner = VipTransaction::create($base + [
            'reference' => 'ALG-DEL-001',
            'customer_id' => $deletedCust->id,
            'customer_name' => $deletedCust->name,
            'customer_email' => $deletedCust->email,
            'customer_phone' => $deletedCust->phone,
            'sell_price' => 20000,
            'status' => VipTransaction::STATUS_SUCCESS,
            'payment_status' => VipTransaction::PAY_PAID,
            'payment_group' => VipTransaction::GROUP_QRIS,
        ]);
        DB::table('vip_transactions')->where('id', $tDeletedOwner->id)->update(['created_at' => '2026-12-22 12:00:00']);

        return [$tReg1, $tReg2, $tGuest1, $tGuest2, $tDeletedOwner];
    }

    public function test_admin_pages_expose_only_terdaftar_and_tamu_options(): void
    {
        $trxView = $this->actingAs($this->admin)->get(route('transactions.index'));
        $trxView->assertOk()
            ->assertSee('Jenis Akun')
            ->assertSee('value="registered">Terdaftar', false)
            ->assertSee('value="guest">Tamu', false)
            ->assertDontSee('value="deleted"', false)
            ->assertDontSee('value="review"', false)
            ->assertDontSee('Perlu Tindakan');

        $custView = $this->actingAs($this->admin)->get(route('customers.index'));
        $custView->assertOk()
            ->assertSee('Jenis Akun')
            ->assertSee('value="registered">Terdaftar', false)
            ->assertSee('value="guest">Tamu', false)
            ->assertDontSee('value="deleted"', false)
            ->assertDontSee('value="review"', false)
            ->assertDontSee('Perlu Ditinjau');
    }

    public function test_transaction_filters_account_type_combinations_search_pagination_and_reset(): void
    {
        $this->seedTransactions();

        // 1. Semua transaksi (tanpa filter = kondisi reset)
        $all = $this->actingAs($this->admin)->getJson(route('transactions.index'));
        $all->assertOk()
            ->assertJsonPath('recordsTotal', 5)
            ->assertJsonPath('recordsFiltered', 5)
            ->assertJsonPath('filteredTotal', 102000);

        // 2. Hanya Terdaftar (hanya akun aktif/non-deleted; ALG-DEL-001 & guest tidak ikut)
        $reg = $this->actingAs($this->admin)->getJson(route('transactions.index', ['account_type' => 'registered']));
        $reg->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('filteredTotal', 40000);
        $this->assertEqualsCanonicalizing(['ALG-REG-001', 'ALG-REG-002'], collect($reg->json('data'))->pluck('reference')->all());
        $this->assertSame(['registered', 'registered'], collect($reg->json('data'))->pluck('account_type')->all());

        // 3. Hanya Tamu (customer_id NULL)
        $guest = $this->actingAs($this->admin)->getJson(route('transactions.index', ['account_type' => 'guest']));
        $guest->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('filteredTotal', 42000);
        $this->assertEqualsCanonicalizing(['ALG-GUEST-001', 'ALG-GUEST-002'], collect($guest->json('data'))->pluck('reference')->all());
        $this->assertSame(['guest', 'guest'], collect($guest->json('data'))->pluck('account_type')->all());

        // 4. Kombinasi: Terdaftar + tanggal + status + metode pembayaran + pencarian
        $combo = $this->actingAs($this->admin)->getJson(route('transactions.index', [
            'account_type' => 'registered',
            'status' => VipTransaction::STATUS_SUCCESS,
            'payment_group' => VipTransaction::GROUP_QRIS,
            'from' => '2026-12-19',
            'to' => '2026-12-21',
            'q' => 'Budi',
        ]));
        $combo->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('filteredTotal', 15000)
            ->assertJsonPath('data.0.reference', 'ALG-REG-001');

        // 5. Pagination mengikuti hasil filter
        $page1 = $this->actingAs($this->admin)->getJson(route('transactions.index', [
            'account_type' => 'guest',
            'start' => 0,
            'length' => 1,
        ]));
        $page1->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonCount(1, 'data');

        $page2 = $this->actingAs($this->admin)->getJson(route('transactions.index', [
            'account_type' => 'guest',
            'start' => 1,
            'length' => 1,
        ]));
        $page2->assertOk()
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonCount(1, 'data');
        $this->assertNotSame($page1->json('data.0.reference'), $page2->json('data.0.reference'));

        // 6. Kategori lama ditolak 422
        $this->actingAs($this->admin)->getJson(route('transactions.index', ['account_type' => 'deleted']))->assertStatus(422);
        $this->actingAs($this->admin)->getJson(route('transactions.index', ['account_type' => 'review']))->assertStatus(422);
    }

    public function test_customer_directory_filters_only_registered_and_guest(): void
    {
        $this->seedTransactions();

        // Total hanya 1 registered (bukan soft-deleted) + 2 guest = 3
        $all = $this->actingAs($this->admin)->getJson(route('customers.index'));
        $all->assertOk()->assertJsonPath('recordsFiltered', 3);

        $reg = $this->actingAs($this->admin)->getJson(route('customers.index', ['status' => 'registered']));
        $reg->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.status', 'registered')
            ->assertJsonPath('data.0.username', 'buditerdaftar');

        $guest = $this->actingAs($this->admin)->getJson(route('customers.index', ['status' => 'guest']));
        $guest->assertOk()->assertJsonPath('recordsFiltered', 2);
        $this->assertSame(['guest', 'guest'], collect($guest->json('data'))->pluck('status')->all());

        // Kategori lama (deleted / review) ditolak 422
        $this->actingAs($this->admin)->getJson(route('customers.index', ['status' => 'deleted']))->assertStatus(422);
        $this->actingAs($this->admin)->getJson(route('customers.index', ['status' => 'review']))->assertStatus(422);
    }
}
