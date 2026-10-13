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
 * Regresi: tombol hapus/ubah/nonaktifkan di panel admin memanggil `/customers/{id}`
 * (tanpa prefix /admin) sehingga selalu 404 "Data tidak ditemukan.".
 */
class AdminCustomerDeleteTest extends TestCase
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

        Schema::dropIfExists('personal_access_tokens');
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });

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

    public function test_page_script_builds_item_urls_from_the_named_admin_route(): void
    {
        $source = file_get_contents(resource_path('views/customers/index.blade.php'));

        $this->assertStringContainsString("item: \"{{ route('customers.index') }}\"", $source);
        $this->assertStringNotContainsString("url('/customers')", $source);
        $this->assertStringEndsWith('/admin/customers', route('customers.index'));
    }

    public function test_the_unprefixed_url_the_old_script_used_is_a_404(): void
    {
        $c = $this->customer('1');

        $this->actingAs($this->admin())
            ->deleteJson("/customers/{$c->id}")
            ->assertStatus(404)
            ->assertJson(['message' => 'Data tidak ditemukan.']);
        $this->assertNotSoftDeleted('customers', ['id' => $c->id]);
    }

    public function test_delete_soft_deletes_only_the_target_and_keeps_transactions(): void
    {
        $target = $this->customer('1');
        $other  = $this->customer('2');
        DB::table('vip_transactions')->insert([
            'reference' => 'TRX-KEEP', 'customer_id' => $target->id, 'kind' => 'game', 'status' => 'success',
        ]);

        $this->actingAs($this->admin())
            ->deleteJson(route('customers.destroy', $target->id))
            ->assertOk()
            ->assertJsonPath('message', "Pelanggan {$target->name} dihapus. Riwayat transaksinya tetap tersimpan.");

        $this->assertSoftDeleted('customers', ['id' => $target->id]);
        $this->assertNotSoftDeleted('customers', ['id' => $other->id]);
        $this->assertSame(1, DB::table('vip_transactions')->where('reference', 'TRX-KEEP')->count());
    }

    public function test_deleting_an_already_deleted_or_missing_customer_is_a_clean_404(): void
    {
        $c = $this->customer('1');
        $c->delete();
        $admin = $this->admin();

        $this->actingAs($admin)->deleteJson(route('customers.destroy', $c->id))
            ->assertStatus(404)
            ->assertJson(['message' => 'Data tidak ditemukan.']);
        $this->actingAs($admin)->deleteJson(route('customers.destroy', 9999))->assertStatus(404);
    }

    public function test_admin_without_delete_permission_is_refused_and_nothing_is_deleted(): void
    {
        $c = $this->customer('1');

        $this->actingAs($this->admin(2))
            ->deleteJson(route('customers.destroy', $c->id), [], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertStatus(403);

        $this->assertNotSoftDeleted('customers', ['id' => $c->id]);
    }

    public function test_guests_cannot_delete(): void
    {
        $c = $this->customer('1');

        $this->deleteJson(route('customers.destroy', $c->id))->assertStatus(401);
        $this->assertNotSoftDeleted('customers', ['id' => $c->id]);
    }
}
