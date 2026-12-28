<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Memisahkan izin RBAC modul `affiliates` dan `maintenance` dari `customers` / `seo`
 *    agar prinsip least privilege terpenuhi. Role `Administrator` otomatis diberi akses
 *    penuh agar deployment tidak mengunci pemilik/admin utama.
 * 2. Menambahkan index `activity_logs(created_at)` untuk menghilangkan full table scan
 *    saat menampilkan aktivitas terbaru di dashboard admin.
 */
return new class extends Migration
{
    private const NEW_MODULES = [
        'affiliates' => 'Program Affiliate',
        'maintenance' => 'Maintenance Website',
    ];

    public function up(): void
    {
        if (Schema::hasTable('modules')) {
            $now = now();
            $adminRoleId = Schema::hasTable('roles')
                ? DB::table('roles')->where('name', Role::ADMINISTRATOR)->value('id')
                : null;

            foreach (self::NEW_MODULES as $slug => $name) {
                $moduleId = DB::table('modules')->where('slug', $slug)->value('id');

                if ($moduleId === null) {
                    $moduleId = DB::table('modules')->insertGetId([
                        'name' => $name,
                        'slug' => $slug,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                if ($adminRoleId !== null && Schema::hasTable('role_permissions')) {
                    $exists = DB::table('role_permissions')
                        ->where('role_id', $adminRoleId)
                        ->where('module_id', $moduleId)
                        ->exists();

                    if (! $exists) {
                        DB::table('role_permissions')->insert([
                            'role_id' => $adminRoleId,
                            'module_id' => $moduleId,
                            'can_view' => 1,
                            'can_create' => 1,
                            'can_edit' => 1,
                            'can_delete' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }

        if (Schema::hasTable('activity_logs') && ! $this->hasIndex('activity_logs', 'idx_activity_logs_created_at')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->index('created_at', 'idx_activity_logs_created_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activity_logs') && $this->hasIndex('activity_logs', 'idx_activity_logs_created_at')) {
            Schema::table('activity_logs', function (Blueprint $table) {
                $table->dropIndex('idx_activity_logs_created_at');
            });
        }

        if (Schema::hasTable('modules')) {
            $ids = DB::table('modules')->whereIn('slug', array_keys(self::NEW_MODULES))->pluck('id');
            if ($ids->isNotEmpty() && Schema::hasTable('role_permissions')) {
                DB::table('role_permissions')->whereIn('module_id', $ids)->delete();
            }
            if ($ids->isNotEmpty()) {
                DB::table('modules')->whereIn('id', $ids)->delete();
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        try {
            foreach (Schema::getIndexes($table) as $index) {
                if (($index['name'] ?? null) === $indexName) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }
};
