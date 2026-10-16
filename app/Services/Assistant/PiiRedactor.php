<?php

namespace App\Services\Assistant;

/**
 * Penyamaran data pribadi pada INPUT yang akan dikirim ke penyedia model (pesan dan riwayat).
 *
 * Tujuan: email, nomor telepon, deretan angka panjang (ID akun, kartu, NIK), dan potongan yang menyerupai
 * kunci API tidak pernah sampai ke penyedia AI.
 *
 * Kode transaksi ALG... sengaja TIDAK disamarkan: itu masukan tool check_order dan bukan data pribadi.
 */
class PiiRedactor
{
    private const EMAIL = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu';

    // Nomor Indonesia: 08xx..., +628xx..., dan "+62 8xx-..." (spasi/strip setelah kode negara).
    private const PHONE = '/(?<!\d)(?:\+?62[\s\-]?|0)8[\d\s\-]{8,13}\d(?!\d)/u';

    private const LONG_DIGITS = '/(?<!\d)\d{9,}(?!\d)/u';

    private const SECRET_LIKE = '/\b(?:AIza[0-9A-Za-z_\-]{20,}|sk-[0-9A-Za-z_\-]{16,}|Bearer\s+[0-9A-Za-z._\-]{16,})/u';

    private const ORDER_CODE = '/ALG\d{12}[A-Z0-9]{10}/i';

    /** Pengganti bila teks tidak dapat diperiksa (mis. UTF-8 tidak valid): lebih baik kehilangan teks daripada membocorkan PII. */
    public const UNPROCESSABLE = '[teks tidak dapat diproses]';

    /**
     * @return array{0: string, 1: int} teks tersamarkan dan jumlah penggantian
     */
    public function redact(string $text): array
    {
        $count = 0;

        // Kode transaksi dipisahkan dulu supaya deret angka di dalamnya tidak ikut disamarkan.
        $parts = preg_split('/(' . trim(self::ORDER_CODE, '/i') . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($parts === false) {
            return [self::UNPROCESSABLE, 1];   // gagal-tertutup: teks yang tak bisa diperiksa tidak pernah diteruskan apa adanya
        }

        foreach ($parts as $i => $part) {
            if (preg_match('/^' . trim(self::ORDER_CODE, '/i') . '$/iu', $part) === 1) {
                continue;
            }
            foreach ([[self::SECRET_LIKE, '[rahasia]'], [self::EMAIL, '[email]'], [self::PHONE, '[nomor]'], [self::LONG_DIGITS, '[angka]']] as [$pattern, $mask]) {
                $replaced = preg_replace($pattern, $mask, $part, -1, $n);
                if ($replaced === null) {
                    // UTF-8 tidak valid / batas backtrack PCRE: JANGAN meloloskan teks yang tidak bisa diperiksa.
                    return [self::UNPROCESSABLE, 1];
                }
                $part   = $replaced;
                $count += $n;
            }
            $parts[$i] = $part;
        }

        return [implode('', $parts), $count];
    }
}
