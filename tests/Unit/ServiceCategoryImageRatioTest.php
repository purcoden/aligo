<?php

namespace Tests\Unit;

use App\Http\Controllers\ServiceCategoryController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Validasi rasio gambar kategori (ServiceCategoryController::rules()) —
 * sejak boleh 1:1 ATAU 2:3 (bukan lagi satu ukuran pixel persis), lihat
 * config('media.service_category.ratios').
 *
 * Test unit murni (tanpa DB/HTTP) langsung ke matchesAllowedRatio() lewat
 * reflection, supaya cepat dan tidak bergantung pada skema DB yang tidak
 * dibuat migration manapun di repo ini (lihat catatan yang sama di
 * PaymentUniqueCodeTest/EmailTemplatesTest).
 */
class ServiceCategoryImageRatioTest extends TestCase
{
    private function ratioMatches(int $width, int $height, array $ratios = [[1, 1], [2, 3]]): bool
    {
        $method = new ReflectionMethod(ServiceCategoryController::class, 'matchesAllowedRatio');
        $method->setAccessible(true);

        // Controller belum perlu diinstansiasi sungguhan — method-nya tidak
        // menyentuh $this sama sekali (murni hitungan rasio).
        $controller = (new \ReflectionClass(ServiceCategoryController::class))->newInstanceWithoutConstructor();

        return $method->invoke($controller, $width, $height, $ratios);
    }

    public function test_exact_square_is_allowed(): void
    {
        $this->assertTrue($this->ratioMatches(1080, 1080));
        $this->assertTrue($this->ratioMatches(512, 512));
        $this->assertTrue($this->ratioMatches(1, 1));
    }

    public function test_exact_2_3_is_allowed(): void
    {
        $this->assertTrue($this->ratioMatches(256, 384));
        $this->assertTrue($this->ratioMatches(800, 1200));
    }

    public function test_near_square_within_rounding_tolerance_is_allowed(): void
    {
        // Mirip data asli OURASTORE yang saya audit sebelumnya (1667x1668,
        // dst) — rasio 0.9994/1.0006, bukan 1.0000 persis.
        $this->assertTrue($this->ratioMatches(1667, 1668));
        $this->assertTrue($this->ratioMatches(1334, 1333));
    }

    public function test_near_2_3_within_rounding_tolerance_is_allowed(): void
    {
        $this->assertTrue($this->ratioMatches(801, 1199));
        $this->assertTrue($this->ratioMatches(1000, 1503));
    }

    public function test_other_ratios_are_rejected(): void
    {
        $this->assertFalse($this->ratioMatches(1920, 1080)); // 16:9
        $this->assertFalse($this->ratioMatches(1200, 630));  // OG 1.91:1
        $this->assertFalse($this->ratioMatches(400, 300));   // 4:3
        $this->assertFalse($this->ratioMatches(256, 341));   // rasio lama sebelum 2:3 (3:4)
    }

    public function test_degenerate_dimensions_are_rejected(): void
    {
        $this->assertFalse($this->ratioMatches(0, 0));
        $this->assertFalse($this->ratioMatches(100, 0));
        $this->assertFalse($this->ratioMatches(0, 100));
    }

    public function test_landscape_2_3_orientation_is_not_confused_with_portrait(): void
    {
        // 3:2 (landscape) BUKAN 2:3 (portrait) — tidak boleh ikut lolos.
        $this->assertFalse($this->ratioMatches(384, 256));
    }
}
