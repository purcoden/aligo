<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Penanda Terdaftar / Tamu / Dihapus / Duplikat di halaman Customer admin.
 * Tiap status diturunkan dari baris database, dan transaksi tidak pernah diubah.
 */
class AdminCustomerStatusTest extends TestCase
{
    use BuildsDashboardFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildDashboardSchema();
        config(['app.debug' => false]);

        foreach (['activity_logs', 'role_permissions', 'modules', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('modules', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
            $t->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('module_id');
            $t->boolean('can_view')->default(false);
            $t->boolean('can_create')->default(false);
            $t->boolean('can_edit')->default(false);
            $t->boolean('can_delete')->default(false);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 15)->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('activity');
            $t->text('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        // Tabel token dibuat oleh migration sungguhan, bukan skema tiruan.
        Schema::dropIfExists('personal_access_tokens');
        (include base_path('database/migrations/2026_10_15_000100_create_personal_access_tokens_table.php'))->up();

        DB::table('modules')->insert(['id' => 1, 'name' => 'Customers', 'slug' => 'customers']);
        // role 1 boleh hapus, role 2 hanya lihat
        DB::table('role_permissions')->insert([
            ['role_id' => 1, 'module_id' => 1, 'can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1],
            ['role_id' => 2, 'module_id' => 1, 'can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0],
        ]);
    }

    private function admin(int $roleId = 1): User
    {
        return User::withoutEvents(fn() => User::create([
            'name' => 'Admin', 'email' => "a{$roleId}@aligo.test", 'role_id' => $roleId, 'password' => 'password-123',
        ]));
    }

    private function customer(string $n): Customer
    {
        return Customer::create([
            'name' => "Cust {$n}", 'username' => "cust{$n}", 'email' => "cust{$n}@mail.test",
            'phone' => '0812000000' . $n, 'password' => 'password-123', 'is_active' => true,
        ]);
    }

    private function rows(array $query = []): array
    {
        $admin = User::where('email', 'a@aligo.test')->first() ?? User::withoutEvents(fn() => User::create([
            'name' => 'Admin', 'email' => 'a@aligo.test', 'role_id' => 1, 'password' => 'password-123',
        ]));

        return $this->actingAs($admin)->getJson(route('customers.index', $query))->assertOk()->json('data');
    }

    private function make(string $n, ?string $email = null, ?string $phone = null): Customer
    {
        return Customer::create([
            'name' => "Cust {$n}", 'username' => "cust{$n}", 'email' => $email ?? "cust{$n}@mail.test",
            'phone' => $phone ?? '0812000000' . $n, 'password' => 'password-123', 'is_active' => true,
        ]);
    }

    private function trx(string $ref, ?int $customerId, ?string $email, ?string $phone): void
    {
        DB::table('vip_transactions')->insert([
            'reference' => $ref, 'customer_id' => $customerId, 'customer_name' => 'Pembeli',
            'customer_email' => $email, 'customer_phone' => $phone, 'kind' => 'game', 'status' => 'success',
        ]);
    }

    public function test_registered_and_guest_are_derived_from_database_state_and_deleted_accounts_preserve_transactions(): void
    {
        $reg = $this->make('1');
        $del = $this->make('2');
        $this->trx('T-1', $reg->id, $reg->email, $reg->phone);
        $this->trx('T-2', $del->id, $del->email, $del->phone);
        $this->trx('T-3', null, 'tamu@mail.test', '081399990000');
        $this->trx('T-4', null, 'tamu@mail.test', '081399990000');
        $del->delete();

        $by = collect($this->rows())->keyBy(fn($r) => $r['email']);

        $this->assertSame('registered', $by['cust1@mail.test']['status']);
        $this->assertSame(1, $by['cust1@mail.test']['transactions_count']);
        $this->assertFalse($by->has('cust2@mail.test'), 'akun soft-deleted tidak lagi tampil di kategori direktori');
        $this->assertSame('guest', $by['tamu@mail.test']['status']);
        $this->assertSame(2, $by['tamu@mail.test']['transactions_count']);
        $this->assertNull($by['tamu@mail.test']['id']);
        $this->assertFalse($by['cust1@mail.test']['is_duplicate']);
        $this->assertFalse($by['tamu@mail.test']['is_duplicate']);
        $this->assertSame(4, DB::table('vip_transactions')->count(), 'riwayat transaksi tidak diubah');
    }

    public function test_detail_eye_uses_the_same_ios_modal_shell_and_icon_as_services(): void
    {
        $modal = view('customers.partials.modals')->render();
        $this->assertStringContainsString('id="customerDetailModal"', $modal);
        $this->assertStringContainsString('modal fade modal-ios', $modal);
        $this->assertStringContainsString('class="ios-group-title"', $modal);

        $page = file_get_contents(resource_path('views/customers/index.blade.php'));
        $services = file_get_contents(resource_path('views/services/index.blade.php'));
        $this->assertStringContainsString('class="icon-action text-primary" title="Detail"', $page);
        $this->assertStringContainsString('class="icon-action text-primary" title="Detail &amp; Harga"', $services);
        $this->assertStringNotContainsString('cp-popup', $page, 'popup SweetAlert lama sudah diganti modal iOS');
    }

    public function test_status_filter_narrows_rows(): void
    {
        $a = $this->make('1');
        $b = $this->make('2');
        $this->trx('T-1', null, 'tamu@mail.test', '081399990000');
        $b->delete();

        $this->assertSame(['cust1@mail.test'], array_column($this->rows(['status' => 'registered']), 'email'));
        $this->assertSame(['tamu@mail.test'], array_column($this->rows(['status' => 'guest']), 'email'));
        $this->assertCount(2, $this->rows());

        $admin = User::where('email', 'a@aligo.test')->firstOrFail();
        $this->actingAs($admin)->getJson(route('customers.index', ['status' => 'deleted']))->assertStatus(422);
    }

    public function test_duplicate_flag_when_email_or_phone_shared_across_identities(): void
    {
        $reg = $this->make('1', 'sama@mail.test', '081211110000');
        // tamu memakai email yang sama dengan akun terdaftar
        $this->trx('T-1', null, 'SAMA@mail.test', '081377770000');
        // tamu lain memakai nomor akun terdaftar dalam format 0xxx vs 62xxx
        $this->trx('T-2', null, 'lain@mail.test', '+6281211110000');
        // tamu murni
        $this->trx('T-3', null, 'unik@mail.test', '081355550000');

        $rows = collect($this->rows());

        // email dinormalisasi huruf kecil: tamu "SAMA@" dan akun "sama@" memakai email yang sama
        $same = $rows->where('email', 'sama@mail.test');
        $this->assertCount(2, $same);
        $this->assertTrue($same->every(fn($r) => $r['is_duplicate'] && $r['needs_review']));
        $other = $rows->firstWhere('email', 'lain@mail.test');
        $this->assertTrue($other['is_duplicate']);
        $this->assertSame(['nomor'], $other['duplicate_on']);
        $this->assertFalse($rows->firstWhere('email', 'unik@mail.test')['is_duplicate']);
        $this->assertSame($reg->id, $same->firstWhere('status', 'registered')['id']);
    }
}
