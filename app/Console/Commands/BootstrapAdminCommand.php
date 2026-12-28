<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Membuat Administrator PERTAMA panel admin FAVOR dari terminal.
 *
 * Panel admin sengaja tidak punya pendaftaran publik dan CheckAccess tidak punya bypass
 * untuk Administrator (semua akses dibaca dari role_permissions), jadi tanpa command ini
 * database kosong tidak punya cara sah untuk login. Command ini:
 *
 *  - hanya berjalan interaktif (nama, email, password diketik di terminal; password tidak
 *    ditampilkan dan tidak ada opsi/argumen/env untuk memberikannya),
 *  - menolak berjalan bila sudah ada akun ber-role Administrator (tidak ada duplikat),
 *  - memakai Hash::make (bcrypt/argon sesuai config hashing) dan tidak punya password bawaan,
 *  - hanya menyentuh: role Administrator, modul admin yang belum ada, role_permissions milik
 *    role Administrator, dan SATU baris users baru. Data pengguna lain tidak diubah,
 *  - menjalankan semuanya dalam satu transaksi di bawah lock, jadi gagal = tidak ada yang tertulis.
 *
 * `--check` hanya membaca (SELECT) dan memperlihatkan apa yang AKAN dibuat.
 */
class BootstrapAdminCommand extends Command
{
    protected $signature = 'favor:bootstrap-admin
                            {--check : Hanya periksa kondisi (read-only), tidak menulis apa pun dan tidak meminta data}';

    protected $description = 'Buat akun Administrator pertama FAVOR secara interaktif (menolak bila Administrator sudah ada)';

    /**
     * Seluruh modul yang dipakai middleware checkAccess di routes/web.php (slug => nama tampilan).
     * Dijaga sinkron oleh tests/Feature/BootstrapAdminCommandTest::test_module_list_covers_every_check_access_slug_in_routes.
     */
    public const ADMIN_MODULES = [
        'services'           => 'Layanan',
        'service-categories' => 'Kategori Layanan',
        'catalog-filters'    => 'Filter Katalog',
        'banners'            => 'Banner Promotion',
        'articles'           => 'Informasi & Berita',
        'transactions'       => 'Transaksi',
        'customers'          => 'Customer',
        'users'              => 'List User',
        'roles'              => 'Role Permission',
        'manual-transfer'    => 'Transfer Manual',
        'payment-settings'   => 'Biaya Layanan',
        'seo'                => 'SEO',
        'vouchers'           => 'Voucher',
        'admin-manual-orders' => 'Order Manual Admin',
        'affiliates'         => 'Program Affiliate',
        'maintenance'        => 'Maintenance Website',
    ];

    private const REQUIRED_TABLES = ['users', 'roles', 'modules', 'role_permissions'];

    private const MAX_ATTEMPTS = 3;

    public function handle(): int
    {
        $checkOnly = (bool) $this->option('check');

        if (! $checkOnly && ! $this->input->isInteractive()) {
            $this->error('DITOLAK: command ini hanya berjalan interaktif (tanpa --no-interaction). Password tidak boleh dikirim lewat argumen, opsi, atau environment.');

            return self::FAILURE;
        }

        if ($problem = $this->preflight()) {
            $this->error('DITOLAK: ' . $problem);

            return self::FAILURE;
        }

        $this->reportPlan();

        if ($checkOnly) {
            $this->info('Mode --check: tidak ada yang ditulis ke database.');

            return self::SUCCESS;
        }

        $name = $this->askName();
        $email = $name === null ? null : $this->askEmail();
        $password = $email === null ? null : $this->askPassword($email);

        if ($name === null || $email === null || $password === null) {
            $this->error('Dibatalkan: input tidak valid setelah ' . self::MAX_ATTEMPTS . ' percobaan. Tidak ada yang ditulis.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->line("  Nama  : {$name}");
        $this->line("  Email : {$email}");
        $this->line('  Role  : ' . Role::ADMINISTRATOR . ' (akses penuh ke ' . count(self::ADMIN_MODULES) . ' modul admin)');
        $this->newLine();

        if (! $this->confirm('Buat akun Administrator ini sekarang?', false)) {
            $this->warn('Dibatalkan oleh operator. Tidak ada yang ditulis.');

            return self::FAILURE;
        }

        $lock = Cache::lock('favor:bootstrap-admin', 120);
        if (! $lock->get()) {
            $this->error('DITOLAK: proses bootstrap-admin lain sedang berjalan.');

            return self::FAILURE;
        }

        try {
            $user = DB::transaction(function () use ($name, $email, $password) {
                // Cek ulang DI DALAM transaksi + lock: kondisi bisa berubah sejak preflight.
                if ($problem = $this->preflight()) {
                    throw new \RuntimeException($problem);
                }
                if (User::query()->where('email', $email)->lockForUpdate()->exists()) {
                    throw new \RuntimeException('Email sudah terdaftar.');
                }

                return $this->createAdministrator($name, $email, $password);
            });
        } catch (Throwable $e) {
            $this->error('GAGAL, tidak ada yang tersimpan: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        $this->newLine();
        $this->info("Administrator dibuat: ID {$user->id} | {$user->email} | role " . Role::ADMINISTRATOR);
        $this->line('Login lewat /admin/login memakai email dan password yang baru Anda ketik.');
        $this->line('Catatan: /admin masih 404 dari internet (Nginx) sampai akses admin dibuka secara terpisah.');

        return self::SUCCESS;
    }

    /**
     * Mengembalikan pesan alasan penolakan, atau null bila aman dilanjutkan. Hanya SELECT.
     */
    private function preflight(): ?string
    {
        foreach (self::REQUIRED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                return "tabel `{$table}` belum ada. Jalankan migrasi lebih dulu (tidak dilakukan oleh command ini).";
            }
        }

        $existing = User::query()
            ->whereIn('role_id', Role::query()->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(Role::ADMINISTRATOR)])->select('id'))
            ->first(['id', 'email']);

        if ($existing) {
            return "akun Administrator sudah ada (ID {$existing->id}). Administrator tambahan dibuat dari panel oleh Administrator yang ada (modul List User), bukan lewat command ini.";
        }

        return null;
    }

    private function reportPlan(): void
    {
        $role = Role::query()->where('name', Role::ADMINISTRATOR)->first();
        $existingModules = DB::table('modules')->whereIn('slug', array_keys(self::ADMIN_MODULES))->pluck('slug')->all();
        $missing = array_diff(array_keys(self::ADMIN_MODULES), $existingModules);

        $this->line('Kondisi saat ini:');
        $this->line('  users                : ' . DB::table('users')->count());
        $this->line('  role Administrator   : ' . ($role ? "sudah ada (ID {$role->id}), akan dipakai ulang" : 'belum ada, akan dibuat'));
        $this->line('  modul admin          : ' . count($existingModules) . ' ada, ' . count($missing) . ' akan dibuat' . ($missing ? ' (' . implode(', ', $missing) . ')' : ''));
        $this->line('  izin Administrator   : view+create+edit+delete untuk ' . count(self::ADMIN_MODULES) . ' modul');
        $this->newLine();
    }

    private function askName(): ?string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $value = trim((string) $this->ask('Nama lengkap Administrator'));
            $v = Validator::make(['name' => $value], ['name' => ['required', 'string', 'max:255']]);
            if (! $v->fails()) {
                return $value;
            }
            $this->warn($v->errors()->first());
        }

        return null;
    }

    private function askEmail(): ?string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $value = strtolower(trim((string) $this->ask('Email Administrator (dipakai untuk login)')));
            $v = Validator::make(['email' => $value], ['email' => ['required', 'email:rfc', 'max:255', 'unique:users,email']]);
            if (! $v->fails()) {
                return $value;
            }
            $this->warn($v->errors()->first());
        }

        return null;
    }

    private function askPassword(string $email): ?string
    {
        $rule = Password::min(12)->letters()->mixedCase()->numbers()->symbols();

        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            // fallback=false: bila terminal tidak bisa menyembunyikan input, gagal, bukan menampilkan password.
            try {
                $password = (string) $this->secret('Password (min. 12 karakter, huruf besar+kecil, angka, simbol; tidak ditampilkan)', false);
                $confirm = (string) $this->secret('Ulangi password', false);
            } catch (Throwable) {
                $this->error('Terminal ini tidak bisa menyembunyikan input password. Jalankan dari terminal interaktif (TTY).');

                return null;
            }

            if (! hash_equals($password, $confirm)) {
                $this->warn('Konfirmasi password tidak sama.');
                continue;
            }

            $v = Validator::make(['password' => $password], ['password' => ['required', $rule]]);
            if ($v->fails()) {
                $this->warn($v->errors()->first());
                continue;
            }

            if (str_contains(strtolower($password), strtolower(explode('@', $email)[0]))) {
                $this->warn('Password tidak boleh memuat bagian depan email.');
                continue;
            }

            return $password;
        }

        return null;
    }

    private function createAdministrator(string $name, string $email, string $password): User
    {
        $now = now();

        $role = Role::query()->firstOrCreate(['name' => Role::ADMINISTRATOR]);

        foreach (self::ADMIN_MODULES as $slug => $label) {
            // Modul yang sudah ada (mis. `vouchers`) dibiarkan apa adanya.
            $moduleId = DB::table('modules')->where('slug', $slug)->value('id')
                ?? DB::table('modules')->insertGetId(['name' => $label, 'slug' => $slug, 'created_at' => $now, 'updated_at' => $now]);

            // Hanya baris milik role Administrator; role lain tidak disentuh.
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->id, 'module_id' => $moduleId],
                ['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        $user = new User();
        $user->forceFill([
            'name'              => $name,
            'email'             => $email,
            'role_id'           => $role->id,
            'password'          => Hash::make($password),
            'email_verified_at' => $now,
        ])->save();

        return $user;
    }
}
