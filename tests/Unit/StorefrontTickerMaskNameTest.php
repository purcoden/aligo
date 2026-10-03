<?php

namespace Tests\Unit;

use App\Support\StorefrontTicker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StorefrontTickerMaskNameTest extends TestCase
{
    #[DataProvider('names')]
    public function test_mask_name(?string $input, string $expected): void
    {
        $this->assertSame($expected, StorefrontTicker::maskName($input));
    }

    public static function names(): array
    {
        return [
            'lebih dari 4' => ['Andika', 'An***ka'],
            '5 karakter' => ['Rizky', 'Ri***ky'],
            '4 karakter' => ['Rian', 'Ri***'],
            '3 karakter' => ['Rio', 'Ri***'],
            '2 karakter' => ['Ay', 'A***'],
            '1 karakter' => ['A', 'A***'],
            'spasi dirapikan' => ["  Budi   Santoso ", 'Bu***so'],
            'multibyte' => ['Éloïse', 'Él***se'],
            'null' => [null, 'Pelanggan'],
            'kosong' => ['   ', 'Pelanggan'],
        ];
    }
}
