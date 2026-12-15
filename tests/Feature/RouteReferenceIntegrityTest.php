<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Setiap route('nama') literal di view harus menunjuk route yang terdaftar. Mencegah menu/tautan
 * yang mengarah ke modul yang tidak ada (mis. products.index) dan membuat halaman error 500.
 */
class RouteReferenceIntegrityTest extends TestCase
{
    public function test_every_literal_route_name_used_in_views_is_registered(): void
    {
        $missing = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = file_get_contents($file->getPathname());
            // Abaikan komentar Blade {{-- ... --}} (boleh menyebut route lama).
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', $source);

            if (preg_match_all("/\broute\(\s*'([A-Za-z0-9_.\-]+)'/", $source, $m)) {
                foreach (array_unique($m[1]) as $name) {
                    // Nama dinamis/parameter (bukan nama route) tidak berisi titik atau strip.
                    if (!Route::has($name) && (str_contains($name, '.') || str_contains($name, '-'))) {
                        $missing[$name][] = str_replace(resource_path('views') . DIRECTORY_SEPARATOR, '', $file->getPathname());
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Route tidak terdaftar dipakai di view: ' . json_encode($missing));
    }

    public function test_admin_sidebar_has_no_product_module_menu(): void
    {
        $this->assertStringNotContainsString("route('products.index')", file_get_contents(resource_path('views/layouts/sidebar.blade.php')));
        $this->assertFalse(Route::has('products.index'));
    }
}
