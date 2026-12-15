<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Membuat/memperbarui dua akun pengujian development lokal (Admin & Customer).
 * Dilindungi guard environment agar TIDAK PERNAH berjalan di production/staging.
 */
class CreateDevAccountsCommand extends Command
{
    protected $signature = 'favor:create-dev-accounts';

    protected $description = 'Buat akun development lokal (Admin & Customer) — hanya diizinkan pada APP_ENV=local';

    public function handle(): int
    {
        if (app()->isProduction() || ! app()->environment('local')) {
            $this->error('DITOLAK: Perintah ini hanya boleh dijalankan pada environment local (APP_ENV=local).');

            return self::FAILURE;
        }

        $username = 'developer';
        $password = 'FavorDev123!';

        // 1. Role Administrator & seluruh 13 modul aktif Admin Dashboard (setara ALIGO)
        $adminRole = Role::firstOrCreate(['name' => Role::ADMINISTRATOR]);

        $modules = [
            ['slug' => 'services',           'name' => 'Layanan'],
            ['slug' => 'service-categories', 'name' => 'Kategori Layanan'],
            ['slug' => 'catalog-filters',    'name' => 'Filter Katalog'],
            ['slug' => 'banners',            'name' => 'Banner Promotion'],
            ['slug' => 'articles',           'name' => 'Informasi & Berita'],
            ['slug' => 'transactions',       'name' => 'Transaksi'],
            ['slug' => 'customers',          'name' => 'Customer'],
            ['slug' => 'users',              'name' => 'List User'],
            ['slug' => 'roles',              'name' => 'Role Permission'],
            ['slug' => 'manual-transfer',    'name' => 'Transfer Manual'],
            ['slug' => 'payment-settings',   'name' => 'Biaya Layanan'],
            ['slug' => 'seo',                'name' => 'SEO'],
            ['slug' => 'admin-manual-orders', 'name' => 'Order Manual Admin'],
            ['slug' => 'vouchers',           'name' => 'Voucher'],
        ];

        $now = now();
        foreach ($modules as $mod) {
            $moduleId = \Illuminate\Support\Facades\DB::table('modules')->where('slug', $mod['slug'])->value('id');
            if (! $moduleId) {
                $moduleId = \Illuminate\Support\Facades\DB::table('modules')->insertGetId([
                    'name' => $mod['name'],
                    'slug' => $mod['slug'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            \Illuminate\Support\Facades\DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $adminRole->id, 'module_id' => $moduleId],
                [
                    'can_view' => 1,
                    'can_create' => 1,
                    'can_edit' => 1,
                    'can_delete' => 1,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        $admin = User::query()->where('email', 'developer@favor.local')->orWhere('name', $username)->first();
        if (! $admin) {
            $admin = new User();
        }
        $admin->forceFill([
            'name' => $username,
            'email' => 'developer@favor.local',
            'phone' => '089900001233',
            'role_id' => $adminRole->id,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ])->save();

        // 2. Akun Customer (guard: customer, tabel: customers)
        $customer = Customer::withTrashed()
            ->where('username', $username)
            ->orWhere('email', 'developer.customer@favor.local')
            ->first();

        if (! $customer) {
            $customer = new Customer();
        } elseif ($customer->trashed()) {
            $customer->restore();
        }

        $customer->forceFill([
            'name' => 'Developer Customer',
            'username' => $username,
            'email' => 'developer.customer@favor.local',
            'phone' => Customer::normalizePhone('089900001234'),
            'password' => Hash::make($password),
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->info("Akun development lokal berhasil disiapkan (APP_ENV=" . app()->environment() . "):");
        $this->line(" - Admin    [ID {$admin->id}] name={$admin->name} | email={$admin->email} | role={$adminRole->name} (guard: web)");
        $this->line(" - Customer [ID {$customer->id}] username={$customer->username} | email={$customer->email} | verified=yes (guard: customer)");

        return self::SUCCESS;
    }
}
