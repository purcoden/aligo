<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Module;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ServiceCategory;
use App\Models\SiteMaintenanceSetting;
use App\Models\User;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\CustomerDirectory;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\Duitku\DuitkuClient;
use App\Services\Payment\OrderAttention;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PostDeploymentBugfixRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $role = Role::firstOrCreate(['name' => Role::ADMINISTRATOR]);
        foreach (['customers' => 'Customers', 'transactions' => 'Transactions'] as $slug => $name) {
            $mod = Module::firstOrCreate(['slug' => $slug], ['name' => $name]);
            RolePermission::updateOrCreate(
                ['role_id' => $role->id, 'module_id' => $mod->id],
                ['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1]
            );
        }

        return User::create([
            'name' => 'Admin Bugfix Test',
            'email' => 'admin.bugfix.'.uniqid().'@aligo.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
        ]);
    }

    public function test_bug1_digiflazz_reconcile_never_auto_fulfills_late_payment_voucher_released_order(): void
    {
        config(['digiflazz.fulfillment_enabled' => true]);

        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_GAME,
            'name' => 'Mobile Legends',
            'label' => 'Mobile Legends',
            'slug' => 'ml-reconcile-guard',
            'is_active' => true,
        ]);
        $svc = VipService::create([
            'service_category_id' => $cat->id,
            'kind' => VipService::KIND_GAME,
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'code' => 'ML86-GUARD',
            'category' => 'Mobile Legends',
            'name' => '86 Diamonds',
            'price_basic' => 20000,
            'margin_type' => 'flat',
            'margin_value' => 2000,
            'sell_price' => 22000,
            'status' => 'available',
            'is_active' => true,
            'unlimited_stock' => true,
        ]);

        $trx = VipTransaction::create([
            'reference' => 'ALG-RECON-HOLD-1',
            'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'kind' => VipService::KIND_GAME,
            'vip_service_id' => $svc->id,
            'service_code' => $svc->code,
            'service_name' => $svc->name,
            'target' => '12345678',
            'quantity' => 1,
            'cost_price' => 20000,
            'sell_price' => 22000,
            'payment_amount' => 22000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_CANCELED,
            'trx_id' => null,
            'meta' => [
                'late_payment_voucher_released' => ['detected_at' => now()->subMinutes(10)->toIso8601String()],
                'attention' => ['reason' => OrderAttention::LATE_PAYMENT_VOUCHER_RELEASED],
            ],
        ]);
        DB::table('vip_transactions')->where('id', $trx->id)->update(['created_at' => now()->subMinutes(10)]);

        $mockFulfill = $this->mock(DigiflazzFulfillmentService::class);
        $mockFulfill->shouldReceive('fulfill')->never();

        Artisan::call('digiflazz:reconcile', ['--only' => 'paid']);

        $this->assertNull($trx->fresh()->trx_id);
    }

    public function test_bug1b_vipayment_reconciler_never_auto_fulfills_late_payment_voucher_released_order(): void
    {
        $trx = VipTransaction::create([
            'reference' => 'ALG-VIP-RECON-HOLD-1',
            'provider' => VipService::PROVIDER_VIPAYMENT,
            'kind' => VipService::KIND_GAME,
            'service_code' => 'ML86-VIP-GUARD',
            'service_name' => '86 Diamonds',
            'target' => '12345678',
            'quantity' => 1,
            'cost_price' => 20000,
            'sell_price' => 22000,
            'payment_amount' => 22000,
            'payment_status' => VipTransaction::PAY_PAID,
            'paid_at' => now()->subMinutes(10),
            'status' => VipTransaction::STATUS_CANCELED,
            'trx_id' => null,
            'meta' => [
                'late_payment_voucher_released' => ['detected_at' => now()->subMinutes(10)->toIso8601String()],
                'attention' => ['reason' => OrderAttention::LATE_PAYMENT_VOUCHER_RELEASED],
            ],
        ]);
        DB::table('vip_transactions')->where('id', $trx->id)->update(['created_at' => now()->subMinutes(10)]);

        $mockOrders = $this->mock(OrderService::class);
        $mockOrders->shouldReceive('fulfill')->never();

        $summary = app(Reconciler::class)->reconcilePaidUnfulfilled();

        $this->assertSame(1, $summary['checked']);
        $this->assertSame(0, $summary['fulfilled']);
        $this->assertSame(1, $summary['stuck']);
        $this->assertNull($trx->fresh()->trx_id);
    }

    public function test_bug2_customer_directory_phone_normalization_parity_and_no_ghost_row(): void
    {
        $reg = Customer::create([
            'name' => 'Member Telepon',
            'username' => 'member_telp',
            'email' => 'member@mail.test',
            'phone' => '081234567890',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);

        // 3 variasi format nomor HP tamu (termasuk tanpa awalan 0/62) + 1 baris simbol saja
        $rows = [
            ['reference' => 'ALG-PH-1', 'customer_name' => 'Tamu A', 'customer_email' => null, 'customer_phone' => '81234567890'],
            ['reference' => 'ALG-PH-2', 'customer_name' => 'Tamu A', 'customer_email' => null, 'customer_phone' => '0812-3456-7890'],
            ['reference' => 'ALG-PH-3', 'customer_name' => 'Tamu A', 'customer_email' => null, 'customer_phone' => '+62 812.3456.7890'],
            ['reference' => 'ALG-PH-GHOST', 'customer_name' => 'Ghost', 'customer_email' => null, 'customer_phone' => '---'],
        ];
        foreach ($rows as $r) {
            DB::table('vip_transactions')->insert([
                'reference' => $r['reference'],
                'customer_id' => null,
                'customer_name' => $r['customer_name'],
                'customer_email' => $r['customer_email'],
                'customer_phone' => $r['customer_phone'],
                'kind' => 'game',
                'service_code' => 'ML86',
                'service_name' => '86 Diamonds',
                'target' => '123456',
                'status' => 'success',
                'payment_status' => VipTransaction::PAY_PAID,
                'sell_price' => 10000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $dir = app(CustomerDirectory::class);
        $page = $dir->paginate([], null, 'desc', 0, 25);

        // Hanya 2 identitas: 1 registered + 1 guest gabungan (tidak ada ghost 'g:|')
        $this->assertSame(2, $page['total']);
        $this->assertCount(2, $page['rows']);
        $this->assertFalse($page['rows']->contains(fn (array $r) => $r['key'] === 'g:|'));

        $guest = $page['rows']->firstWhere('status', 'guest');
        $this->assertNotNull($guest);
        $this->assertSame('6281234567890', $guest['phone']);
        $this->assertSame(3, $guest['transactions_count']);
        $this->assertTrue($guest['is_duplicate']);
        $this->assertSame(['nomor'], $guest['duplicate_on']);

        // Buka detail modal tamu dengan nomor '81234567890' tidak boleh 404
        $profile = $dir->profile(null, null, '81234567890');
        $this->assertNotNull($profile);
        $this->assertSame(3, $profile['transactions_count']);
        $this->assertCount(3, $profile['transactions']);
        $this->assertCount(1, $profile['candidates']);
        $this->assertSame($reg->id, $profile['candidates'][0]['id']);
    }

    public function test_bug3_guest_profile_transactions_not_lost_when_over_250_other_guest_orders_exist(): void
    {
        // 1 transaksi tamu lama tanpa email
        DB::table('vip_transactions')->insert([
            'reference' => 'ALG-OLD-GUEST-1',
            'customer_id' => null,
            'customer_name' => 'Tamu Lama',
            'customer_email' => null,
            'customer_phone' => '081999888777',
            'kind' => 'game',
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '123456',
            'status' => 'success',
            'payment_status' => VipTransaction::PAY_PAID,
            'sell_price' => 15000,
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        // 260 transaksi tamu baru dari nomor lain (tanpa email)
        $bulk = [];
        for ($i = 1; $i <= 260; $i++) {
            $bulk[] = [
                'reference' => "ALG-BULK-{$i}",
                'customer_id' => null,
                'customer_name' => "Other {$i}",
                'customer_email' => null,
                'customer_phone' => '08130000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'kind' => 'game',
                'service_code' => 'ML86',
                'service_name' => '86 Diamonds',
                'target' => '123456',
                'status' => 'success',
                'payment_status' => VipTransaction::PAY_PAID,
                'sell_price' => 5000,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('vip_transactions')->insert($bulk);

        $profile = app(CustomerDirectory::class)->profile(null, null, '081999888777');

        $this->assertNotNull($profile);
        $this->assertSame(1, $profile['transactions_count']);
        $this->assertCount(1, $profile['transactions']);
        $this->assertSame('ALG-OLD-GUEST-1', $profile['transactions'][0]['reference']);
    }

    public function test_bug4_soft_deleted_customer_preserves_history_without_polluting_registered_or_guest_filters(): void
    {
        $admin = $this->createAdmin();

        $cust = Customer::create([
            'name' => 'Deleted Cust',
            'username' => 'delcust_trx',
            'email' => 'delcust@mail.test',
            'phone' => '081255556666',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);

        $trx = VipTransaction::create([
            'reference' => 'ALG-DEL-CUST-1',
            'kind' => VipService::KIND_GAME,
            'service_code' => 'ML86',
            'service_name' => '86 Diamonds',
            'target' => '123456',
            'quantity' => 1,
            'cost_price' => 10000,
            'sell_price' => 12000,
            'payment_amount' => 12000,
            'payment_status' => VipTransaction::PAY_PAID,
            'status' => VipTransaction::STATUS_SUCCESS,
            'customer_id' => $cust->id,
            'customer_name' => $cust->name,
            'customer_email' => $cust->email,
            'customer_phone' => $cust->phone,
        ]);

        $cust->delete();

        // Histori transaksi tetap muncul pada tampilan Semua
        $allRes = $this->actingAs($admin)->getJson(route('transactions.index'))->assertOk();
        $this->assertSame([$trx->reference], array_column($allRes->json('data'), 'reference'));

        // Filter registered (hanya akun aktif) & guest (hanya customer_id NULL) sama-sama konsisten
        $regRes = $this->actingAs($admin)->getJson(route('transactions.index', ['account_type' => 'registered']))->assertOk();
        $this->assertSame([], array_column($regRes->json('data'), 'reference'));

        $guestRes = $this->actingAs($admin)->getJson(route('transactions.index', ['account_type' => 'guest']))->assertOk();
        $this->assertSame([], array_column($guestRes->json('data'), 'reference'));
    }

    public function test_bug5_and_bug6_datatable_length_validation_underscore_search_and_all_sort_columns(): void
    {
        $admin = $this->createAdmin();

        // Dataset kosong terlebih dahulu
        $empty = $this->actingAs($admin)->getJson(route('customers.index'))->assertOk();
        $this->assertSame(0, $empty->json('recordsTotal'));
        $this->assertSame([], $empty->json('data'));

        // length > 100 ditolak 422
        $this->actingAs($admin)->getJson(route('customers.index', ['length' => 500]))->assertStatus(422);
        $this->actingAs($admin)->getJson(route('customers.index', ['length' => 100]))->assertOk();

        Customer::create([
            'name' => 'John Literal',
            'username' => 'john_doe',
            'email' => 'john_doe@mail.test',
            'phone' => '081211112222',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        Customer::create([
            'name' => 'John Wildcard',
            'username' => 'johnXdoe',
            'email' => 'johnxdoe@mail.test',
            'phone' => '081211113333',
            'password' => Hash::make('Password123!'),
            'is_active' => false,
        ]);

        // Pencarian dengan karakter '_' diperlakukan literal (bukan wildcard SQL)
        $search = $this->actingAs($admin)->getJson(route('customers.index', ['q' => 'john_doe']))->assertOk();
        $this->assertSame(['john_doe'], array_column($search->json('data'), 'username'));

        // Uji semua kolom sortable pada CustomerDirectory
        $dir = app(CustomerDirectory::class);
        foreach (['name', 'username', 'email', 'phone', 'created_at', 'last_login_at', 'transactions_count', 'paid_total'] as $col) {
            $sorted = $dir->paginate([], $col, 'asc', 0, 10);
            $this->assertSame(2, $sorted['filtered'], "Sort column {$col} harus berhasil");
        }
    }

    public function test_hardening_duitku_empty_channel_list_uses_short_ttl_and_recovers(): void
    {
        Cache::flush();
        config([
            'duitku.merchant_code' => 'D25083',
            'duitku.api_key' => 'test-secret-empty-list',
            'duitku.is_production' => false,
            'duitku.base_url' => 'https://sandbox.duitku.com/webapi/api/merchant',
            'duitku.channel_cache_minutes' => 60,
            'duitku.channel_negative_cache_seconds' => 90,
        ]);

        Http::fake([
            'sandbox.duitku.com/*' => Http::sequence()
                ->push(['responseCode' => '00', 'paymentFee' => []], 200)
                ->push([
                    'responseCode' => '00',
                    'paymentFee' => [
                        ['paymentMethod' => 'SP', 'paymentName' => 'QRIS', 'totalFee' => '0'],
                        ['paymentMethod' => 'BC', 'paymentName' => 'BCA VA', 'totalFee' => '4000'],
                    ],
                ], 200),
        ]);

        // 1. Respons kosong dicache pendek (90 detik)
        $client1 = new DuitkuClient;
        $this->assertSame([], $client1->activeChannelCodes());
        Http::assertSentCount(1);

        // Request baru dalam jendela 90 detik memakai negative cache (tidak memukul API lagi)
        $client2 = new DuitkuClient;
        $this->assertSame([], $client2->activeChannelCodes());
        Http::assertSentCount(1);

        // 2. Setelah 95 detik negative cache kedaluwarsa -> otomatis pulih saat Duitku kembali normal
        $this->travel(95)->seconds();
        $client3 = new DuitkuClient;
        $this->assertSame(['SP', 'BC'], $client3->activeChannelCodes());
        Http::assertSentCount(2);

        // 3. Daftar normal dicache selama 60 menit (masih utuh setelah 120 detik tambahan)
        $this->travel(120)->seconds();
        $client4 = new DuitkuClient;
        $this->assertSame(['SP', 'BC'], $client4->activeChannelCodes());
        Http::assertSentCount(2);
    }

    public function test_site_maintenance_setting_current_is_singleton_and_concurrency_safe(): void
    {
        SiteMaintenanceSetting::flushCache();
        DB::table('site_maintenance_settings')->delete();

        // Inisialisasi pertama menciptakan tepat 1 baris
        $first = SiteMaintenanceSetting::current();
        $this->assertTrue($first->exists);
        $this->assertSame(1, SiteMaintenanceSetting::query()->count());

        // Simulasikan kontensi lock saat tabel kosong (dua worker concurrent)
        SiteMaintenanceSetting::flushCache();
        DB::table('site_maintenance_settings')->delete();

        $lock = Cache::lock(SiteMaintenanceSetting::INIT_LOCK_KEY, 10);
        $this->assertTrue($lock->get());

        try {
            $contended = SiteMaintenanceSetting::current();
            $this->assertFalse($contended->exists);
            $this->assertSame(0, SiteMaintenanceSetting::query()->count());
            // Fallback tidak boleh mencemari cache 60 detik
            $this->assertNull(Cache::get(SiteMaintenanceSetting::CACHE_KEY));
        } finally {
            $lock->release();
        }

        // Setelah lock dilepas, pemanggilan berikutnya membuat tepat 1 baris dan menyimpannya ke cache
        $created = SiteMaintenanceSetting::current();
        $this->assertTrue($created->exists);
        $this->assertSame(1, SiteMaintenanceSetting::query()->count());
        $this->assertInstanceOf(SiteMaintenanceSetting::class, Cache::get(SiteMaintenanceSetting::CACHE_KEY));
    }
}
