<?php

namespace Tests\Feature;

use App\Console\Commands\BootstrapAdminCommand;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Hanya berjalan pada DB sqlite :memory: (phpunit.xml). Tidak pernah menyentuh favor_prod.
 */
class BootstrapAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Str0ng!Passphrase#42';

    private function run_interactive(string $email = 'owner@example.test', string $password = self::PASSWORD, string $confirm = self::PASSWORD)
    {
        return $this->artisan('favor:bootstrap-admin')
            ->expectsQuestion('Nama lengkap Administrator', 'Owner FAVOR')
            ->expectsQuestion('Email Administrator (dipakai untuk login)', $email)
            ->expectsQuestion('Password (min. 12 karakter, huruf besar+kecil, angka, simbol; tidak ditampilkan)', $password)
            ->expectsQuestion('Ulangi password', $confirm);
    }

    public function test_creates_administrator_with_hashed_password_role_and_full_permissions(): void
    {
        $this->run_interactive()
            ->expectsConfirmation('Buat akun Administrator ini sekarang?', 'yes')
            ->assertSuccessful();

        $user = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertTrue($user->isAdministrator());

        foreach (array_keys(BootstrapAdminCommand::ADMIN_MODULES) as $slug) {
            foreach (['view', 'create', 'edit', 'delete'] as $action) {
                $this->assertTrue($user->hasAccess($slug, $action), "{$slug}:{$action}");
            }
        }
        $this->assertSame(1, User::count());
    }

    public function test_refuses_when_an_administrator_already_exists_and_changes_nothing(): void
    {
        $role = Role::create(['name' => Role::ADMINISTRATOR]);
        User::forceCreate(['name' => 'Lama', 'email' => 'lama@example.test', 'password' => Hash::make('x'), 'role_id' => $role->id]);
        $before = [User::count(), DB::table('modules')->count(), DB::table('role_permissions')->count()];

        $this->artisan('favor:bootstrap-admin')->assertFailed();

        $this->assertSame($before, [User::count(), DB::table('modules')->count(), DB::table('role_permissions')->count()]);
    }

    public function test_refuses_non_interactive_mode(): void
    {
        $this->artisan('favor:bootstrap-admin', ['--no-interaction' => true])->assertFailed();
        $this->assertSame(0, User::count());
    }

    public function test_check_mode_writes_nothing(): void
    {
        $this->artisan('favor:bootstrap-admin', ['--check' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Role::count());
        $this->assertSame(0, DB::table('role_permissions')->count());
    }

    public function test_declining_confirmation_writes_nothing(): void
    {
        $this->run_interactive()
            ->expectsConfirmation('Buat akun Administrator ini sekarang?', 'no')
            ->assertFailed();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Role::count());
    }

    public function test_rejects_mismatched_and_weak_passwords(): void
    {
        $this->artisan('favor:bootstrap-admin')
            ->expectsQuestion('Nama lengkap Administrator', 'Owner')
            ->expectsQuestion('Email Administrator (dipakai untuk login)', 'owner@example.test')
            ->expectsQuestion('Password (min. 12 karakter, huruf besar+kecil, angka, simbol; tidak ditampilkan)', 'short')
            ->expectsQuestion('Ulangi password', 'short')
            ->expectsQuestion('Password (min. 12 karakter, huruf besar+kecil, angka, simbol; tidak ditampilkan)', 'short')
            ->expectsQuestion('Ulangi password', 'short')
            ->expectsQuestion('Password (min. 12 karakter, huruf besar+kecil, angka, simbol; tidak ditampilkan)', 'short')
            ->expectsQuestion('Ulangi password', 'short')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_does_not_touch_existing_users_or_other_roles(): void
    {
        $other = Role::create(['name' => 'Staff']);
        // Migrasi voucher sudah menyemai modul `vouchers` (sama seperti produksi): pakai baris itu, jangan insert ulang.
        $module = (int) DB::table('modules')->where('slug', 'vouchers')->value('id');
        $this->assertGreaterThan(0, $module);
        DB::table('role_permissions')->insert(['role_id' => $other->id, 'module_id' => $module, 'can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::forceCreate(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => Hash::make('x'), 'role_id' => $other->id]);
        $hashBefore = $staff->password;

        $this->run_interactive()
            ->expectsConfirmation('Buat akun Administrator ini sekarang?', 'yes')
            ->assertSuccessful();

        $this->assertSame($hashBefore, $staff->fresh()->password);
        $this->assertSame(1, DB::table('modules')->where('slug', 'vouchers')->count(), 'modul yang sudah ada tidak diduplikasi');
        $perm = DB::table('role_permissions')->where('role_id', $other->id)->get();
        $this->assertCount(1, $perm);
        $this->assertSame([1, 0, 0, 0], [(int) $perm[0]->can_view, (int) $perm[0]->can_create, (int) $perm[0]->can_edit, (int) $perm[0]->can_delete]);
    }

    public function test_duplicate_email_is_rejected_then_reprompted(): void
    {
        $other = Role::create(['name' => 'Staff']);
        User::forceCreate(['name' => 'Staff', 'email' => 'dipakai@example.test', 'password' => Hash::make('x'), 'role_id' => $other->id]);

        $this->artisan('favor:bootstrap-admin')
            ->expectsQuestion('Nama lengkap Administrator', 'Owner')
            ->expectsQuestion('Email Administrator (dipakai untuk login)', 'Dipakai@Example.test') // huruf besar: dinormalisasi lalu bentrok
            ->expectsQuestion('Email Administrator (dipakai untuk login)', 'baru@example.test')
            ->expectsQuestion('Password (min. 12 karakter, huruf besar+kecil, angka, simbol; tidak ditampilkan)', self::PASSWORD)
            ->expectsQuestion('Ulangi password', self::PASSWORD)
            ->expectsConfirmation('Buat akun Administrator ini sekarang?', 'yes')
            ->assertSuccessful();

        $this->assertSame(1, User::where('email', 'dipakai@example.test')->count());
        $this->assertSame('Staff', User::where('email', 'dipakai@example.test')->first()->role->name);
        $this->assertTrue(User::where('email', 'baru@example.test')->firstOrFail()->isAdministrator());
    }

    public function test_failure_inside_transaction_leaves_no_partial_data(): void
    {
        $modulesBefore = DB::table('modules')->pluck('slug')->all(); // hanya `vouchers` hasil migrasi

        // Gagal DI TENGAH penulisan (setelah role, modul, dan permission sudah di-insert, saat insert user).
        \Illuminate\Support\Facades\Event::listen('eloquent.creating: ' . User::class, function () {
            throw new \RuntimeException('simulasi kegagalan insert user');
        });

        $this->run_interactive()
            ->expectsConfirmation('Buat akun Administrator ini sekarang?', 'yes')
            ->assertFailed();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Role::count());
        $this->assertSame($modulesBefore, DB::table('modules')->pluck('slug')->all(), 'modul yang di-insert sebelum kegagalan harus ikut di-rollback');
        $this->assertSame(0, DB::table('role_permissions')->count());
    }

    public function test_module_list_covers_every_check_access_slug_in_routes(): void
    {
        $slugs = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $mw) {
                if (is_string($mw) && str_starts_with($mw, 'checkAccess:')) {
                    $slugs[explode(',', substr($mw, 12))[0]] = true;
                }
            }
        }

        $this->assertNotEmpty($slugs);
        $this->assertEqualsCanonicalizing(array_keys($slugs), array_keys(BootstrapAdminCommand::ADMIN_MODULES));
    }

    public function test_no_default_credentials_or_public_registration_route(): void
    {
        $this->assertFalse(Route::has('register'));
        $this->assertSame(0, User::count());
    }
}
