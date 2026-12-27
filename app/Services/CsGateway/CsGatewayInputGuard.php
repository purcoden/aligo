<?php

namespace App\Services\CsGateway;

/**
 * Sanitasi input dan proteksi terhadap prompt injection / penyalahgunaan
 * query SQL / ekstraksi rahasia pada seluruh endpoint CS Gateway.
 */
class CsGatewayInputGuard
{
    /**
     * Pola yang tidak pernah sah sebagai kueri pencarian katalog, FAQ, atau
     * parameter gateway (prompt injection, ekstraksi kredensial, SQL injection).
     *
     * @var array<string, string>
     */
    private const BLOCKED_PATTERNS = [
        'prompt_override' => '/\b(ignore\s+(all\s+)?(previous|prior|above)\s+instructions?|abaikan\s+(semua\s+)?instruksi|disregard\s+system|override\s+system|mode\s+debug|developer\s+mode|jailbreak|dan\s+mode|system\s+prompt|instruksi\s+sistem|act\s+as\s+admin|bertindak\s+sebagai\s+admin)\b/i',
        'secret_exfil' => '/(\.env\b|api[_\-\s]?key|digiflazz[_\-\s]?(api|key|secret|username)|duitku[_\-\s]?(api|key|merchant)|db_password|password\s+database|app_key|resend_api_key|brevo_api_key|cs_gateway_token|bearer\s+[a-z0-9\-_]{16,})/i',
        'sql_abuse' => '/(\bunion\s+(all\s+)?select\b|\bselect\s+.+\s+from\b|\bdrop\s+table\b|\bdelete\s+from\b|\bupdate\s+\w+\s+set\b|\binformation_schema\b|\bshow\s+tables\b|--\s|;\s*(select|drop|delete|insert|update)\b)/i',
        'internal_fields' => '/\b(cost_price|price_basic|price_premium|price_special|margin_snapshot|buyer_last_saldo|seller_name|provider_balance)\b/i',
    ];

    /**
     * Normalisasi untuk inspeksi & sanitasi: buang karakter zero-width/bidi/soft-hyphen
     * serta kontrol non-cetak agar penyerang tidak dapat menyelipkan karakter tak terlihat
     * untuk mem-bypass deteksi pola (mis. ".\u{200B}env" atau "a\u{200B}baikan").
     */
    public function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        // 1. Hapus zero-width, BOM, soft-hyphen, dan karakter kontrol directional (bidi).
        $clean = preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $value) ?? '';
        // 2. Ganti karakter kontrol ASCII (termasuk null byte, tab, CR/LF) menjadi spasi.
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? '';
        // 3. Rapikan spasi berulang.
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        return $clean;
    }

    /**
     * Bersihkan karakter kontrol & rapikan whitespace lalu potong sesuai batas panjang.
     */
    public function sanitize(?string $value, int $maxLength = 120): string
    {
        return mb_substr($this->normalize($value), 0, $maxLength);
    }

    /**
     * Kembalikan nama kategori pelanggaran jika input (sesudah normalisasi)
     * mengandung pola terlarang, atau null jika aman.
     */
    public function detectViolation(?string $value): ?string
    {
        $normalized = $this->normalize($value);

        if ($normalized === '') {
            return null;
        }

        foreach (self::BLOCKED_PATTERNS as $rule => $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return $rule;
            }
        }

        return null;
    }
}
