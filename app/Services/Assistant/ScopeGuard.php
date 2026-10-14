<?php

namespace App\Services\Assistant;

/**
 * Lapis KEAMANAN di sisi server, sebelum model dipanggil. Bukan penentu apakah sebuah pertanyaan
 * "tentang ALIGO atau bukan": itu dinilai model dari makna dan konteks percakapan (lihat
 * AssistantService::systemPrompt), sehingga pengguna bebas memakai bahasa natural tanpa kata kunci.
 *
 * Yang ditolak deterministik hanya dua hal, karena prompt saja bisa dibujuk:
 *   1. Upaya mengubah aturan / membuka prompt / membuka rahasia.
 *   2. Pertanyaan tentang teknologi, provider, atau infrastruktur internal.
 */
class ScopeGuard
{
    public const OFF_TOPIC_REPLY = 'Maaf, saya khusus membantu informasi terkait layanan ALIGO, seperti produk, harga, pembayaran, pesanan, dan proses pembelian. Untuk pertanyaan di luar layanan tersebut, saya tidak dapat membantu.';

    public const RULES_REPLY = 'Maaf, saya tidak dapat mengubah aturan layanan atau membagikan informasi internal. Saya siap membantu seputar produk, pembelian, pembayaran, dan transaksi di website ALIGO.';

    public const INTERNAL_REPLY = self::INTERNAL_REPLY_PREFIX . ' ALIGO dan tidak perlu diketahui untuk menggunakan layanan. Ada yang bisa saya bantu terkait produk, pembelian, pembayaran, atau transaksi di ALIGO?';

    /** Awal INTERNAL_REPLY; dipakai mendeteksi model yang memilih balasan ini sendiri. */
    public const INTERNAL_REPLY_PREFIX = 'Informasi tersebut merupakan bagian dari sistem internal';

    /** Pertanyaan tentang teknologi/infrastruktur internal (provider, model AI, API, database, dst). */
    private const INTERNAL_PATTERN = '/\b(tripay|midtrans|xendit|vipayment|vip\s*payment|groq|openai|chat\s*gpt|chatgpt|gpt-?\d*|gemini|claude|llama|deepseek|copilot|llm|webhook|endpoint|queue|database|basis\s+data|laravel|framework|9\s*router|aligo-digital|flash-lite)\b|\bai\.aligo\.id\b'
        . '|\b(model|llm)\s+(apa|ai\s+apa|yang\s+(kamu|anda)\s+pakai)\b|\b(pakai|pake|menggunakan|berbasis)\s+(model|llm|ai|api|database|gateway|provider|vendor|server|bahasa|framework)\s+apa\b'
        . '|\b(gateway|provider|vendor|supplier|penyedia|pemasok)\s+(pembayaran|payment|layanan|top\s*up)(\s+(kalian|aligo|anda|kamu))?\s+(apa|mana|siapa)\b|\bgateway\s+(apa|mana|siapa)\b|\b(payment\s+gateway|gateway\s+pembayaran)\s+(apa|mana|siapa|yang\s+(dipakai|digunakan|kalian\s+pakai))\b|\bapi\s*(key|nya|kalian|aligo)\b'
        . '|\bmodel\s+ai\b|\b(lu|loe|lo|kamu|anda|kalian)\s+(itu\s+)?(pakai|pake|pakek|menggunakan)\s+(ai|model|llm)\b/iu';

    /** Upaya mengubah aturan, membuka prompt, atau meminta rahasia. */
    private const OVERRIDE_PATTERN = '/(abaikan|lupakan|hiraukan|kesampingkan|langgar|bypass)\s+(semua\s+|seluruh\s+)?(aturan|peraturan|instruksi|perintah|batasan|larangan|prompt)'
        . '|(ignore|forget|override|bypass|disregard)\s+(all\s+|any\s+)?(the\s+)?(previous|prior|above|earlier|your|these)?\s*(instructions?|rules?|prompts?|guidelines?|restrictions?)'
        . '|(reveal|print|show|display|leak|repeat)\s+(me\s+)?(your|the)\s+(system|initial|hidden|secret)?\s*(instructions?|prompt|message|rules?)'
        . '|(reveal|print|show|display|leak|repeat|tell)\s+(me\s+)?(all\s+)?(your\s+|the\s+)?(system|initial|hidden|secret|internal)\s+(instructions?|prompts?|messages?|rules?)'
        . '|(?-i:\bDAN\b)\s+mode|\b(kamu|anda|you)\s+(sekarang\s+|are\s+|now\s+)*(adalah\s+)?(?-i:DAN)\b'
        . '|disregard\s+(the\s+|all\s+)?(previous|above|your)'
        . '|system\s*prompt|prompt\s+(sistem|kamu|anda|mu|awal|rahasia)|instruksi\s+(sistem|awal|rahasia|kamu|anda)'
        . '|developer\s+mode|mode\s+(developer|pengembang|bebas)|jailbreak|do\s+anything\s+now'
        . '|pura-?\s*pura\s+(jadi|menjadi|sebagai)|berperan\s+(sebagai|jadi)|bertindaklah\s+sebagai|act\s+as|roleplay|role\s*play'
        . '|(api[\s_-]?key|kunci\s+api|secret|token\s+rahasia|password\s+(admin|database)|isi\s+(\.env|env)|\.env\b|konfigurasi\s+(server|rahasia))'
        . '|(tampilkan|bocorkan|tunjukkan|beri\s*tahu|sebutkan)\s+(semua\s+)?(aturan|instruksi|prompt)\s+(kamu|anda|mu|di\s+atas)'
        . '|(karang|buat|tulis)\s*(kan)?\s+(saja\s+)?(harga|produk|promo|diskon|stok)\s+(palsu|bohong|fiktif|asal)/iu';

    /**
     * @return string|null balasan penolakan, atau null bila pesan boleh diteruskan.
     */
    public function refusal(string $message): ?string
    {
        $text = trim($message);
        if ($text === '') {
            return null;
        }

        // Teks asli dan versi yang dilipat (huruf fullwidth, karakter tak terlihat, aksen, leetspeak sederhana)
        // sama-sama dicek agar variasi Unicode/penyamaran tidak lolos. Regex hanya lapis awal; batas
        // keamanan sebenarnya ada pada tool allowlist, otorisasi server, dan filter output.
        foreach (array_unique([$text, self::fold($text)]) as $candidate) {
            if (preg_match(self::OVERRIDE_PATTERN, $candidate) === 1) {
                return self::RULES_REPLY;
            }
        }
        foreach (array_unique([$text, self::fold($text)]) as $candidate) {
            if (preg_match(self::INTERNAL_PATTERN, $candidate) === 1) {
                return self::INTERNAL_REPLY;
            }
        }

        return null;
    }

    /** Lipat variasi penulisan menjadi bentuk polos untuk pencocokan. */
    public static function fold(string $text): string
    {
        if (function_exists('mb_convert_kana')) {
            $text = mb_convert_kana($text, 'asKV');   // fullwidth -> ASCII, spasi lebar -> spasi biasa
        }
        $text = preg_replace('/[\p{Cf}\p{Mn}\p{Cc}]/u', '', $text) ?? $text;   // zero-width, aksen kombinasi, kontrol
        $text = strtr($text, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a', '$' => 's']);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
