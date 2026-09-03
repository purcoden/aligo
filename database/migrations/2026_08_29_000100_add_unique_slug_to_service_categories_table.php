<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Slug dipakai storefront sebagai kunci URL (/produk/{slug}) tapi sampai
| sekarang tidak pernah dijamin unik: kunci unik tabel ini (kind, name),
| sedangkan slug dihasilkan dari Str::slug($name) yang meratakan tanda baca.
| Data produksi sudah memuat contohnya — "Honkai: Star Rail" (id 8) dan
| "Honkai Star Rail" (id 70) sama-sama menghasilkan slug yang identik.
|
| Tanpa indeks unik, route model binding akan diam-diam mengambil baris
| pertama dan satu kategori menjadi tidak pernah bisa dibuka.
*/
return new class extends Migration
{
    public function up(): void
    {
        $this->deduplicate();

        Schema::table('service_categories', function (Blueprint $table) {
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
        });
    }

    /** Sisipkan sufiks angka pada slug kembar, baris tertua dipertahankan. */
    private function deduplicate(): void
    {
        $duplicates = DB::table('service_categories')
            ->select('slug')
            ->groupBy('slug')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('slug');

        foreach ($duplicates as $slug) {
            $ids = DB::table('service_categories')
                ->where('slug', $slug)
                ->orderBy('id')
                ->pluck('id')
                ->slice(1);

            foreach ($ids as $id) {
                DB::table('service_categories')
                    ->where('id', $id)
                    ->update(['slug' => $this->availableSlug($slug)]);
            }
        }
    }

    private function availableSlug(string $base): string
    {
        $suffix = 2;

        while (DB::table('service_categories')->where('slug', $base . '-' . $suffix)->exists()) {
            $suffix++;
        }

        return $base . '-' . $suffix;
    }
};
