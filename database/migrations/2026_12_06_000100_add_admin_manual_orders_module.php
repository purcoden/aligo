<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul izin khusus untuk order manual admin (pesanan tanpa pembayaran pelanggan, payment_status 'manual').
 *
 * Hanya menambah baris modul. TIDAK memberi izin ke role mana pun: pemilik/Administrator harus
 * mencentang izin "create" untuk role yang dipercaya lewat halaman Role, sehingga tidak ada order
 * manual yang bisa dibuat sebelum diotorisasi secara sadar.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('modules') && ! DB::table('modules')->where('slug', 'admin-manual-orders')->exists()) {
            DB::table('modules')->insert(['name' => 'Order Manual Admin', 'slug' => 'admin-manual-orders', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('modules')) {
            $ids = DB::table('modules')->where('slug', 'admin-manual-orders')->pluck('id');
            if ($ids->isNotEmpty() && Schema::hasTable('role_permissions')) {
                DB::table('role_permissions')->whereIn('module_id', $ids)->delete();
            }
            DB::table('modules')->whereIn('id', $ids)->delete();
        }
    }
};
