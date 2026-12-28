<?php

namespace Tests\Unit;

use App\Services\Payment\QrisQrGenerator;
use InvalidArgumentException;
use Tests\TestCase;

class QrisQrGeneratorTest extends TestCase
{
    public static function validEmvQris(string $merchant = 'ALIGO DIGITAL', int $amount = 25000): string
    {
        $amountStr = (string) $amount;
        $body = '000201'
            . '010212'
            . '26300014ID.CO.QRIS.WWW010812345678'
            . '52045999'
            . '5303360'
            . '54' . sprintf('%02d', strlen($amountStr)) . $amountStr
            . '5802ID'
            . '59' . sprintf('%02d', strlen($merchant)) . $merchant
            . '6007JAKARTA'
            . '6304';

        return $body . QrisQrGenerator::crc16Ccitt($body);
    }

    public function test_valid_emv_qris_payload_passes_validation_and_extracts_merchant(): void
    {
        $gen = new QrisQrGenerator();
        $payload = self::validEmvQris('ALIGO STORE', 50000);

        $this->assertTrue($gen->isValidPayload($payload));
        $this->assertSame('ALIGO STORE', $gen->extractMerchantName($payload));
    }

    public function test_invalid_payloads_are_rejected(): void
    {
        $gen = new QrisQrGenerator();
        $valid = self::validEmvQris();
        $badCrc = substr($valid, 0, -4) . '0000';
        if (str_ends_with($valid, '0000')) {
            $badCrc = substr($valid, 0, -4) . 'FFFF';
        }

        $cases = [
            null,
            '',
            '   ',
            'https://sandbox.duitku.com/topup/pay',
            '000201short6304ABCD',
            $badCrc,
            "000201\n5802ID63040000",
            substr($valid, 0, -1),
        ];

        foreach ($cases as $case) {
            $this->assertFalse($gen->isValidPayload($case), 'Payload should be rejected: ' . var_export($case, true));
        }
    }

    public function test_render_png_produces_valid_scannable_png_binary(): void
    {
        $gen = new QrisQrGenerator();
        $payload = self::validEmvQris();

        $png = $gen->renderPng($payload, scale: 8);

        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $info = @getimagesizefromstring($png);
        $this->assertIsArray($info);
        $this->assertSame('image/png', $info['mime']);
        $this->assertGreaterThan(200, $info[0]);
        $this->assertSame($info[0], $info[1]);
    }

    public function test_render_png_throws_on_invalid_payload(): void
    {
        $gen = new QrisQrGenerator();

        $this->expectException(InvalidArgumentException::class);
        $gen->renderPng('not-a-valid-qris');
    }
}
