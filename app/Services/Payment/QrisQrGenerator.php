<?php

namespace App\Services\Payment;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use InvalidArgumentException;
use RuntimeException;

/**
 * Validator payload EMVCo QRIS dan generator gambar QR PNG lokal (in-memory).
 *
 * Dipakai untuk merender `meta.qr_string` Duitku API v2 secara native di
 * halaman pembayaran ALIGO tanpa mengirim pelanggan ke domain eksternal dan
 * tanpa menulis berkas QR ke direktori publik.
 */
class QrisQrGenerator
{
    private const MIN_LENGTH = 32;
    private const MAX_LENGTH = 1024;

    /**
     * Validasi struktur dasar dan checksum CRC-16/CCITT-FALSE payload EMVCo QRIS.
     */
    public function isValidPayload(?string $payload): bool
    {
        if (! is_string($payload)) {
            return false;
        }

        $length = strlen($payload);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            return false;
        }

        // Hanya karakter ASCII printable (0x20..0x7E) tanpa control char / newline.
        if (preg_match('/^[\x20-\x7E]+$/', $payload) !== 1) {
            return false;
        }

        // Payload Format Indicator EMVCo QRIS standar: tag 00, panjang 02, nilai 01.
        if (! str_starts_with($payload, '000201')) {
            return false;
        }

        // Harus diakhiri tag CRC (63), panjang 04, diikuti 4 digit hex.
        if (preg_match('/6304([0-9A-Fa-f]{4})$/', $payload, $matches) !== 1) {
            return false;
        }

        // Pastikan struktur TLV top-level konsisten sampai akhir payload.
        $fields = $this->parseTopLevelTlv($payload);
        if ($fields === null || ! isset($fields['00'], $fields['63'])) {
            return false;
        }

        $expectedCrc = strtoupper($matches[1]);
        $computedCrc = self::crc16Ccitt(substr($payload, 0, -4));

        return hash_equals($expectedCrc, $computedCrc);
    }

    /**
     * Ambil nama merchant (EMVCo tag 59) dari payload QRIS bila tersedia.
     */
    public function extractMerchantName(?string $payload): ?string
    {
        if (! $this->isValidPayload($payload)) {
            return null;
        }

        $fields = $this->parseTopLevelTlv((string) $payload);
        $name = trim((string) ($fields['59'] ?? ''));

        return $name !== '' ? $name : null;
    }

    /**
     * Render payload EMVCo QRIS menjadi biner PNG in-memory dengan quiet zone putih.
     *
     * Menggunakan QRMatrix dari chillerlan/php-qrcode lalu merender langsung lewat
     * GD agar kompatibel penuh dengan PHP 8.2–8.5 (tanpa pemanggilan imagedestroy()
     * yang deprecated di PHP 8.5).
     */
    public function renderPng(string $payload, int $scale = 10): string
    {
        if (! $this->isValidPayload($payload)) {
            throw new InvalidArgumentException('Payload QRIS tidak valid.');
        }

        $scale = max(4, min(16, $scale));

        $options = new QROptions([
            'eccLevel'      => EccLevel::M,
            'addQuietzone'  => true,
            'quietzoneSize' => 3,
        ]);

        $matrix = (new QRCode($options))->getQRMatrix($payload);
        $moduleCount = $matrix->getSize();
        $sizePx = $moduleCount * $scale;

        $image = imagecreatetruecolor($sizePx, $sizePx);
        if ($image === false) {
            throw new RuntimeException('Gagal menginisialisasi kanvas PNG QRIS.');
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $sizePx - 1, $sizePx - 1, $white);

        for ($y = 0; $y < $moduleCount; $y++) {
            for ($x = 0; $x < $moduleCount; $x++) {
                if ($matrix->check($x, $y)) {
                    imagefilledrectangle(
                        $image,
                        $x * $scale,
                        $y * $scale,
                        (($x + 1) * $scale) - 1,
                        (($y + 1) * $scale) - 1,
                        $black
                    );
                }
            }
        }

        ob_start();
        $ok = imagepng($image, null, 6);
        $binary = ob_get_clean();
        unset($image);

        if (! $ok || ! is_string($binary) || $binary === '' || @getimagesizefromstring($binary) === false) {
            throw new RuntimeException('Gagal menghasilkan gambar PNG QRIS.');
        }

        return $binary;
    }

    /**
     * Hitung CRC-16/CCITT-FALSE (poly 0x1021, init 0xFFFF) sesuai spesifikasi EMVCo.
     */
    public static function crc16Ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(sprintf('%04X', $crc));
    }

    /**
     * @return array<string, string>|null
     */
    private function parseTopLevelTlv(string $payload): ?array
    {
        $fields = [];
        $offset = 0;
        $total = strlen($payload);

        while ($offset < $total) {
            if ($offset + 4 > $total) {
                return null;
            }

            $tag = substr($payload, $offset, 2);
            $lenStr = substr($payload, $offset + 2, 2);

            if (! ctype_digit($tag) || ! ctype_digit($lenStr)) {
                return null;
            }

            $len = (int) $lenStr;
            $valStart = $offset + 4;

            if ($valStart + $len > $total) {
                return null;
            }

            $fields[$tag] = substr($payload, $valStart, $len);
            $offset = $valStart + $len;
        }

        return $offset === $total ? $fields : null;
    }
}
