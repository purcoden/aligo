<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migrasi awal image_derivatives SUDAH berjalan di produksi dan tidak boleh diubah; kolom `variant`
 * ditambahkan lewat migrasi susulan. Tes ini memastikan: fresh install, upgrade dari skema yang
 * sudah ada (dengan data), idempoten, kompatibel dengan penulisan kode lama, dan rollback.
 */
class ImageDerivativesMigrationTest extends TestCase
{
    private function initial(): object
    {
        return require base_path('database/migrations/2026_10_05_000100_create_image_derivatives_table.php');
    }

    private function addVariant(): object
    {
        return require base_path('database/migrations/2026_10_06_000100_add_variant_to_image_derivatives_table.php');
    }

    private function row(array $extra = []): array
    {
        return array_merge([
            'disk' => 'r2_public', 'source_path' => 'banners/original/a.jpg', 'source_size' => 1000,
            'status' => 'ready', 'created_at' => now(), 'updated_at' => now(),
        ], $extra);
    }

    public function test_the_original_migration_is_untouched_and_still_has_the_old_shape(): void
    {
        $this->initial()->up();

        $this->assertFalse(Schema::hasColumn('image_derivatives', 'variant'), 'migrasi awal tidak boleh memuat variant');
        $this->assertTrue(Schema::hasIndex('image_derivatives', ['disk', 'source_path'], 'unique'));
    }

    public function test_fresh_install_runs_both_migrations(): void
    {
        $this->initial()->up();
        $this->addVariant()->up();

        $this->assertTrue(Schema::hasColumn('image_derivatives', 'variant'));
        $this->assertTrue(Schema::hasIndex('image_derivatives', ['disk', 'source_path', 'variant'], 'unique'));
        $this->assertFalse(Schema::hasIndex('image_derivatives', ['disk', 'source_path'], 'unique'), 'kunci unik lama dilepas');
    }

    public function test_upgrade_keeps_existing_rows_and_marks_them_optimized(): void
    {
        $this->initial()->up();   // skema yang sudah ada di produksi
        foreach ([
            $this->row(['source_path' => 'banners/original/a.jpg', 'derivative_path' => 'banners/original/optimized/a.webp', 'derivative_width' => 1974, 'status' => 'ready']),
            $this->row(['source_path' => 'banners/original/b.webp', 'status' => 'skipped', 'reason' => 'already-webp']),
            $this->row(['source_path' => 'service-categories/c.jpg', 'status' => 'failed', 'reason' => 'verify-failed']),
        ] as $existing) {
            DB::table('image_derivatives')->insert($existing);
        }
        $before = DB::table('image_derivatives')->orderBy('id')->get(['id', 'disk', 'source_path', 'source_size', 'derivative_path', 'derivative_width', 'status', 'reason'])->toArray();

        $this->addVariant()->up();

        $this->assertSame(3, DB::table('image_derivatives')->count(), 'tidak ada baris hilang/duplikat');
        $this->assertSame(['optimized'], DB::table('image_derivatives')->pluck('variant')->unique()->values()->all(), 'semua baris lama = optimized');
        $after = DB::table('image_derivatives')->orderBy('id')->get(['id', 'disk', 'source_path', 'source_size', 'derivative_path', 'derivative_width', 'status', 'reason'])->toArray();
        $this->assertEquals($before, $after, 'data lama tidak berubah sama sekali');
    }

    public function test_after_upgrade_an_image_can_hold_a_main_derivative_and_variants_but_no_duplicates(): void
    {
        $this->initial()->up();
        DB::table('image_derivatives')->insert($this->row());
        $this->addVariant()->up();

        DB::table('image_derivatives')->insert($this->row(['variant' => 'w1280', 'derivative_width' => 1280]));   // boleh
        $this->assertSame(2, DB::table('image_derivatives')->count());

        $this->expectException(QueryException::class);
        DB::table('image_derivatives')->insert($this->row(['variant' => 'w1280']));                               // duplikat varian: ditolak
    }

    public function test_the_old_unique_rule_still_blocks_duplicate_main_rows(): void
    {
        $this->initial()->up();
        $this->addVariant()->up();
        DB::table('image_derivatives')->insert($this->row());

        $this->expectException(QueryException::class);
        DB::table('image_derivatives')->insert($this->row());   // (disk, source_path, 'optimized') ganda
    }

    public function test_code_that_does_not_know_about_variant_keeps_working_during_a_rolling_deploy(): void
    {
        $this->initial()->up();
        $this->addVariant()->up();

        DB::table('image_derivatives')->insert($this->row());   // tanpa kolom variant (kode lama)

        $this->assertSame('optimized', DB::table('image_derivatives')->value('variant'));
    }

    public function test_the_upgrade_is_idempotent_and_safe_to_rerun(): void
    {
        $this->initial()->up();
        DB::table('image_derivatives')->insert($this->row());

        $migration = $this->addVariant();
        $migration->up();
        $migration->up();   // dijalankan ulang (mis. setelah berhenti di tengah)

        $this->assertSame(1, DB::table('image_derivatives')->count());
        $this->assertTrue(Schema::hasIndex('image_derivatives', ['disk', 'source_path', 'variant'], 'unique'));
        $this->assertFalse(Schema::hasIndex('image_derivatives', ['disk', 'source_path'], 'unique'));
    }

    public function test_rollback_removes_variants_and_restores_the_original_shape(): void
    {
        $this->initial()->up();
        DB::table('image_derivatives')->insert($this->row());
        $migration = $this->addVariant();
        $migration->up();
        DB::table('image_derivatives')->insert($this->row(['variant' => 'w1280', 'derivative_width' => 1280]));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('image_derivatives', 'variant'));
        $this->assertTrue(Schema::hasIndex('image_derivatives', ['disk', 'source_path'], 'unique'));
        $this->assertSame(1, DB::table('image_derivatives')->count(), 'derivatif utama tetap, varian (bisa dibuat ulang) dibuang');
    }
}
