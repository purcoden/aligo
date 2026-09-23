<?php

namespace Tests\Feature;

use App\Models\VipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * `php artisan prices:apply-audit` — dry-run default, --apply menulis is_active,
 * sell_price, dan margin flat; modal tidak pernah berubah; harga di bawah modal
 * dilewati; produk tak ada di CSV tidak disentuh.
 */
class ApplyPriceAuditCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        config(['vipayment.price_tier' => 'basic', 'vipayment.price_rounding' => 100]);

        Schema::dropIfExists('vip_services');
        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('code', 64);
            $table->string('category')->nullable();
            $table->string('name')->nullable();
            $table->json('meta')->nullable();
            $table->unsignedBigInteger('price_basic')->default(0);
            $table->unsignedBigInteger('price_premium')->default(0);
            $table->unsignedBigInteger('price_special')->default(0);
            $table->unsignedBigInteger('sell_price')->default(0);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->string('margin_type', 10)->nullable();
            $table->decimal('margin_value', 12, 2)->nullable();
            $table->timestamps();
        });

        $this->seed3();

        $this->dir = storage_path('framework/testing/audit-' . uniqid());
        File::ensureDirectoryExists($this->dir);

        file_put_contents($this->dir . '/rekomendasi_harga_produk.csv',
            "kelompok,kode,status,harga_jual_rekomendasi\n" .
            "Game & Streaming,G1,Tersedia,10900\n" .
            "Game & Streaming,G2,Tersedia,9000\n" .      // di bawah modal 9500
            "Game & Streaming,GHILANG,Tersedia,5000\n" . // tidak ada di DB
            "Pulsa & PPOB,P1,Empty,6100\n"
        );
        file_put_contents($this->dir . '/rekomendasi_harga_sosmed.csv',
            "id,status,min,jual_per1000_normal\n" .
            "S1,Tersedia,10,7600\n"
        );
    }

    private function seed3(): void
    {
        $now = now();
        DB::table('vip_services')->insert([
            ['kind' => 'game', 'meta' => null, 'code' => 'G1', 'name' => 'Satu', 'price_basic' => 10400, 'sell_price' => 10900, 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['kind' => 'game', 'meta' => null, 'code' => 'G2', 'name' => 'Dua', 'price_basic' => 9500, 'sell_price' => 9900, 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['kind' => 'game', 'meta' => null, 'code' => 'G3', 'name' => 'Tiga (tak ada di CSV)', 'price_basic' => 1000, 'sell_price' => 1100, 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['kind' => 'prepaid', 'meta' => null, 'code' => 'P1', 'name' => 'Pulsa', 'price_basic' => 5600, 'sell_price' => 5900, 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['kind' => 'social', 'code' => 'S1', 'name' => 'Sosmed', 'meta' => json_encode(['min' => 10, 'max' => 1000]), 'price_basic' => 4696, 'sell_price' => 4900, 'is_active' => true, 'margin_type' => 'percent', 'margin_value' => 5, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function row(string $code): object
    {
        return DB::table('vip_services')->where('code', $code)->first();
    }

    public function test_dry_run_tidak_menulis_apa_pun(): void
    {
        $this->artisan('prices:apply-audit', ['--dir' => $this->dir, '--report' => $this->dir . '/r.md'])->assertSuccessful();

        $this->assertSame(10900, (int) $this->row('G1')->sell_price);
        $this->assertSame(9900, (int) $this->row('G2')->sell_price);
        $this->assertTrue((bool) $this->row('P1')->is_active);
        $this->assertFileExists($this->dir . '/r.md');
        $this->assertStringContainsString('GHILANG', file_get_contents($this->dir . '/r.md'));
    }

    public function test_apply_mengubah_harga_status_dan_melewati_di_bawah_modal(): void
    {
        $this->artisan('prices:apply-audit', [
            '--apply' => true, '--dir' => $this->dir, '--backup-dir' => $this->dir, '--report' => $this->dir . '/r.md',
        ])->assertSuccessful();

        $g1 = $this->row('G1');
        $this->assertSame('flat', $g1->margin_type);
        $this->assertSame(500.0, (float) $g1->margin_value);
        $this->assertSame(10900, (int) $g1->sell_price);
        $this->assertSame(10400, (int) $g1->price_basic, 'modal tidak boleh berubah');

        // di bawah modal: harga & margin tidak disentuh
        $g2 = $this->row('G2');
        $this->assertSame(9900, (int) $g2->sell_price);
        $this->assertSame('percent', $g2->margin_type);

        // tidak ada di CSV: utuh
        $this->assertSame(1100, (int) $this->row('G3')->sell_price);

        // Empty -> nonaktif + harga baru
        $p1 = $this->row('P1');
        $this->assertFalse((bool) $p1->is_active);
        $this->assertSame(6100, (int) $p1->sell_price);

        // sosmed: harga per 1000
        $this->assertSame(7600, (int) $this->row('S1')->sell_price);
        $this->assertStringContainsString('S1 - Sosmed (min 10)', file_get_contents($this->dir . '/r.md'));
        $this->assertNotEmpty(glob($this->dir . '/vip_services_before_price_audit_*.csv'));
    }

    public function test_harga_bertahan_setelah_recalculate_sync(): void
    {
        $this->artisan('prices:apply-audit', [
            '--apply' => true, '--dir' => $this->dir, '--backup-dir' => $this->dir, '--report' => $this->dir . '/r.md',
        ])->assertSuccessful();

        // Rumus model (dipakai hook saving() dan sync) harus menghasilkan harga yang sama.
        // Versi SQL sync memakai GREATEST/CEIL (MySQL) sehingga tidak bisa dijalankan di sqlite.
        $this->assertSame(10900, VipService::where('code', 'G1')->first()->calculateSellPrice());
        $this->assertSame(7600, VipService::where('code', 'S1')->first()->calculateSellPrice());
    }

    public function test_harga_sosmed_dihitung_per_1000_saat_pesan(): void
    {
        $service = new VipService(['kind' => 'social', 'sell_price' => 7600, 'price_basic' => 4696]);

        $this->assertSame(760, $service->sellPriceFor(100));
        $this->assertSame(7600, $service->sellPriceFor(1000));
        $this->assertSame(470, $service->costPriceFor(100));

        $game = new VipService(['kind' => 'game', 'sell_price' => 10900, 'price_basic' => 10400]);
        $this->assertSame(10900, $game->sellPriceFor(1));
    }
}
