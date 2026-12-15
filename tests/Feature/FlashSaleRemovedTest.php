<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Flash Sale sudah dihapus total: tidak ada endpoint, UI, kelas, perintah artisan, maupun
 * struktur database yang tersisa. Tes ini menjaga agar tidak ada yang menghidupkannya kembali
 * tanpa sengaja.
 */
class FlashSaleRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_endpoints_and_routes_are_gone(): void
    {
        $this->assertFalse(Route::has('flash-sales.index'));
        $this->assertFalse(Route::has('flash-sales.store'));

        foreach (['/admin/flash-sales', '/admin/flash-sales/create', '/admin/flash-sales/services/search'] as $uri) {
            $this->get($uri)->assertNotFound();
        }

        $this->post('/admin/flash-sales', [])->assertNotFound();
    }

    public function test_classes_and_artisan_command_are_gone(): void
    {
        foreach (['App\Models\FlashSale', 'App\Models\FlashSaleItem', 'App\Models\FlashSaleIpClaim',
            'App\Services\FlashSale\FlashSalePricing', 'App\Services\Digiflazz\DigiflazzFlashSaleBuilder',
            'App\Http\Controllers\FlashSaleController'] as $class) {
            $this->assertFalse(class_exists($class), $class);
        }

        $this->assertArrayNotHasKey('digiflazz:rebuild-flash-sale', Artisan::all());
    }

    public function test_database_structure_is_gone(): void
    {
        foreach (['flash_sales', 'flash_sale_items', 'flash_sale_ip_claims'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }

        $this->assertFalse(Schema::hasColumn('vip_transactions', 'flash_sale_item_id'));
    }

    public function test_public_pages_have_no_flash_sale_ui(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/flash|tgz-countdown|data-ends-at/i', $home);

        $this->get('/katalog/cari')->assertStatus(200);
    }

    public function test_no_active_flash_sale_reference_remains_in_application_sources(): void
    {
        // Pengecualian sengaja: penanda legacy yang sudah tersimpan di data lama, dan nama env lama
        // yang masih dibaca sebagai cadangan agar .env yang ada tidak mengubah perilaku.
        $allowed = [
            'app/Services/Payment/OrderAttention.php',
            'config/client_ip.php',
            'config/vouchers.php',
            'app/Services/Assistant/AssistantService.php',   // "flash-lite" = nama model AI, bukan Flash Sale
            'app/Services/Assistant/ScopeGuard.php',
        ];

        $hits = [];
        foreach (['app', 'config', 'routes', 'resources/views', 'public/css', 'public/assets/js', 'public/assets/css', 'database/seeders'] as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($it as $file) {
                if (! $file->isFile() || ! preg_match('/\.(php|js|css)$/', $file->getFilename()) || str_contains($file->getFilename(), 'admin-theme')) {
                    continue;
                }

                $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen(base_path()) + 1));

                if (in_array($rel, $allowed, true)) {
                    continue;
                }

                if (preg_match('/flash[\s_\-]?sale|flashsale|tgz-fs-|FlashQuota/i', (string) file_get_contents($file->getPathname()))) {
                    $hits[] = $rel;
                }
            }
        }

        $this->assertSame([], $hits, 'Referensi Flash Sale tersisa: ' . implode(', ', $hits));
    }
}
