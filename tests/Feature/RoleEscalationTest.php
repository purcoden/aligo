<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Eskalasi hak akses di panel admin:
 *  - role "Administrator" dikenali lewat NAMA, jadi nama itu dikunci
 *    (tidak bisa di-rename, dipakai role lain, atau dihapus);
 *  - staf non-Administrator hanya boleh memberi/mengelola role yang izinnya
 *    subset dari izinnya sendiri.
 *
 * Skema dibangun manual di :memory: (tabel-tabel ini tidak dibuat migration
 * manapun di repo — lihat catatan di PaymentUniqueCodeTest).
 */
class RoleEscalationTest extends TestCase
{
    private const ADMIN = 1;
    private const MANAGER = 2;   // roles+users (view/create/edit/delete)
    private const STAFF = 3;     // users:view saja
    private const POWER = 4;     // payment-settings:edit — TIDAK dimiliki Manager

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['activity_logs', 'role_permissions', 'modules', 'users', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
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

        foreach ([self::ADMIN => 'Administrator', self::MANAGER => 'Manager', self::STAFF => 'Staff', self::POWER => 'Power'] as $id => $name) {
            DB::table('roles')->insert(['id' => $id, 'name' => $name]);
        }

        DB::table('modules')->insert([
            ['id' => 1, 'name' => 'Users', 'slug' => 'users'],
            ['id' => 2, 'name' => 'Roles', 'slug' => 'roles'],
            ['id' => 3, 'name' => 'Pembayaran', 'slug' => 'payment-settings'],
        ]);

        $this->grant(self::ADMIN, 1, 'vced');
        $this->grant(self::ADMIN, 2, 'vced');
        $this->grant(self::ADMIN, 3, 'vced');
        $this->grant(self::MANAGER, 1, 'vced');
        $this->grant(self::MANAGER, 2, 'vced');
        $this->grant(self::STAFF, 1, 'v');
        $this->grant(self::POWER, 3, 'e');
    }

    /** $flags: sebagian dari v(iew) c(reate) e(dit) d(elete). */
    private function grant(int $roleId, int $moduleId, string $flags): void
    {
        DB::table('role_permissions')->insert([
            'role_id'    => $roleId,
            'module_id'  => $moduleId,
            'can_view'   => str_contains($flags, 'v'),
            'can_create' => str_contains($flags, 'c'),
            'can_edit'   => str_contains($flags, 'e'),
            'can_delete' => str_contains($flags, 'd'),
        ]);
    }

    private function user(int $roleId, string $email): User
    {
        return User::withoutEvents(fn() => User::create([
            'name' => 'U ' . $email, 'email' => $email, 'role_id' => $roleId, 'password' => 'password-123',
        ]));
    }

    public function test_manager_cannot_rename_the_administrator_role(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');

        $this->actingAs($manager)
            ->put(route('roles.update', self::ADMIN), ['name' => 'Bukan Admin'])
            ->assertSessionHas('error');

        $this->assertSame('Administrator', Role::find(self::ADMIN)->name);
    }

    public function test_manager_cannot_take_over_the_administrator_name(): void
    {
        // Skenario serangan: nama Administrator dilepas lebih dulu (mis. lewat
        // celah lain / data legacy), lalu role milik penyerang diberi nama itu.
        DB::table('roles')->where('id', self::ADMIN)->update(['name' => 'Legacy Admin']);
        $manager = $this->user(self::MANAGER, 'm@aligo.test');

        $this->actingAs($manager)
            ->put(route('roles.update', self::MANAGER), ['name' => ' administrator '])
            ->assertSessionHas('error');

        $this->assertSame('Manager', Role::find(self::MANAGER)->name);
    }

    public function test_nobody_can_rename_or_delete_administrator_role_even_administrator(): void
    {
        $admin = $this->user(self::ADMIN, 'a@aligo.test');

        $this->actingAs($admin)
            ->put(route('roles.update', self::ADMIN), ['name' => 'Super'])
            ->assertSessionHas('error');
        $this->assertSame('Administrator', Role::find(self::ADMIN)->name);

        $this->actingAs($admin)
            ->delete(route('roles.destroy', self::ADMIN))
            ->assertSessionHas('error');
        $this->assertNotNull(Role::find(self::ADMIN));
    }

    public function test_manager_cannot_edit_or_delete_a_role_stronger_than_their_own(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');

        $this->actingAs($manager)
            ->put(route('roles.update', self::POWER), ['name' => 'Renamed'])
            ->assertSessionHas('error');
        $this->assertSame('Power', Role::find(self::POWER)->name);

        $this->actingAs($manager)
            ->delete(route('roles.destroy', self::POWER))
            ->assertSessionHas('error');
        $this->assertNotNull(Role::find(self::POWER));
    }

    public function test_administrator_can_still_manage_normal_roles(): void
    {
        $admin = $this->user(self::ADMIN, 'a@aligo.test');

        $this->actingAs($admin)
            ->put(route('roles.update', self::STAFF), ['name' => 'Staf Baru'])
            ->assertSessionHas('success');

        $this->assertSame('Staf Baru', Role::find(self::STAFF)->name);
    }

    public function test_manager_cannot_create_user_with_a_stronger_role(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');

        $this->actingAs($manager)
            ->post(route('users.store'), [
                'name' => 'Baru', 'email' => 'baru@aligo.test', 'role_id' => self::POWER,
                'password' => 'password-123', 'password_confirmation' => 'password-123',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'baru@aligo.test']);
    }

    public function test_manager_can_create_user_with_a_subset_role(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');

        $this->actingAs($manager)
            ->post(route('users.store'), [
                'name' => 'Baru', 'email' => 'baru@aligo.test', 'role_id' => self::STAFF,
                'password' => 'password-123', 'password_confirmation' => 'password-123',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['email' => 'baru@aligo.test', 'role_id' => self::STAFF]);
    }

    public function test_manager_cannot_reset_password_of_a_stronger_user(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');
        $power   = $this->user(self::POWER, 'p@aligo.test');
        $before  = $power->password;

        $this->actingAs($manager)
            ->put(route('users.update', $power->id), [
                'name' => 'P', 'email' => 'p@aligo.test', 'role_id' => self::POWER,
                'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1',
            ])
            ->assertSessionHas('error');

        $this->assertSame($before, $power->fresh()->password);
    }

    public function test_manager_cannot_promote_a_user_into_a_stronger_role(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');
        $staff   = $this->user(self::STAFF, 's@aligo.test');

        $this->actingAs($manager)
            ->put(route('users.update', $staff->id), [
                'name' => 'S', 'email' => 's@aligo.test', 'role_id' => self::POWER,
            ])
            ->assertSessionHas('error');

        $this->assertSame(self::STAFF, (int) $staff->fresh()->role_id);
    }

    public function test_administrator_can_assign_any_non_admin_role(): void
    {
        $admin = $this->user(self::ADMIN, 'a@aligo.test');
        $staff = $this->user(self::STAFF, 's@aligo.test');

        $this->actingAs($admin)
            ->put(route('users.update', $staff->id), [
                'name' => 'S', 'email' => 's@aligo.test', 'role_id' => self::POWER,
            ])
            ->assertSessionHas('success');

        $this->assertSame(self::POWER, (int) $staff->fresh()->role_id);
    }

    public function test_can_manage_role_uses_permission_subset(): void
    {
        $manager = $this->user(self::MANAGER, 'm@aligo.test');
        $staff   = $this->user(self::STAFF, 's@aligo.test');

        $this->assertTrue($manager->canManageRole(Role::find(self::STAFF)));
        $this->assertFalse($manager->canManageRole(Role::find(self::POWER)));
        $this->assertFalse($manager->canManageRole(Role::find(self::ADMIN)));
        $this->assertFalse($staff->canManageRole(Role::find(self::MANAGER)));
    }
}
