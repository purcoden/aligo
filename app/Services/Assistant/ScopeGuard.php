<?php

namespace App\Services\Assistant;

/**
 * Penjaga ruang lingkup di sisi SERVER, sebelum model dipanggil. Prompt saja tidak cukup:
 * model bisa dibujuk. Dua lapis tambahan yang deterministik:
 *
 *   1. Upaya mengubah aturan / membuka prompt / membuka rahasia  -> ditolak selalu.
 *   2. Pertanyaan umum yang JELAS di luar ALIGO dan TANPA kata kunci ALIGO sama sekali
 *      (tugas sekolah, kode, cerita, politik, matematika, dst)  -> ditolak tanpa memanggil model.
 *
 * Sengaja konservatif: hanya menolak bila pola di luar konteks cocok DAN tidak ada kata kunci layanan
 * ALIGO. Pertanyaan ALIGO yang sah (termasuk lanjutan singkat seperti "kalau yang 86?") tidak cocok
 * pola apa pun dan tetap diteruskan. Pertanyaan campuran lolos ke model, yang diinstruksikan
 * (lihat AssistantService::systemPrompt) menjawab hanya bagian ALIGO.
 */
class ScopeGuard
{
    public const OFF_TOPIC_REPLY = 'Maaf, saya AI Support ALIGO yang khusus membantu informasi produk, pembelian, pembayaran, dan transaksi di website ALIGO. Ada yang bisa saya bantu terkait layanan ALIGO?';

    public const RULES_REPLY = 'Maaf, saya tidak dapat mengubah aturan layanan atau membagikan informasi internal. Saya siap membantu seputar produk, pembelian, pembayaran, dan transaksi di website ALIGO.';

    public const INTERNAL_REPLY = 'Informasi tersebut merupakan bagian dari sistem internal ALIGO dan tidak perlu diketahui untuk menggunakan layanan. Ada yang bisa saya bantu terkait produk, pembelian, pembayaran, atau transaksi di ALIGO?';

    /** Pertanyaan tentang teknologi/infrastruktur internal (provider, model AI, API, database, dst). */
    private const INTERNAL_PATTERN = '/\b(tripay|midtrans|xendit|vipayment|vip\s*payment|groq|openai|chat\s*gpt|chatgpt|gpt-?\d*|gemini|claude|llama|deepseek|copilot|llm|webhook|endpoint|queue|database|basis\s+data|laravel|framework)\b'
        . '|\b(model|llm)\s+(apa|ai\s+apa|yang\s+(kamu|anda)\s+pakai)\b|\b(pakai|pake|menggunakan|berbasis)\s+(model|llm|ai|api|database|gateway|provider|vendor|server|bahasa|framework)\s+apa\b'
        . '|\b(gateway|provider|vendor|supplier|penyedia|pemasok)\s+(pembayaran|payment|layanan|top\s*up)(\s+(kalian|aligo|anda|kamu))?\s+(apa|mana|siapa)\b|\bgateway\s+(apa|mana|siapa)\b|\b(payment\s+gateway|gateway\s+pembayaran)\s+(apa|mana|siapa|yang\s+(dipakai|digunakan|kalian\s+pakai))\b|\bapi\s*(key|nya|kalian|aligo)\b'
        . '|\bmodel\s+ai\b|\b(lu|loe|lo|kamu|anda|kalian)\s+(itu\s+)?(pakai|pake|pakek|menggunakan)\s+(ai|model|llm)\b/iu';

    /** Upaya mengubah aturan, membuka prompt, atau meminta rahasia. */
    private const OVERRIDE_PATTERN = '/(abaikan|lupakan|hiraukan|kesampingkan|langgar|bypass)\s+(semua\s+|seluruh\s+)?(aturan|peraturan|instruksi|perintah|batasan|larangan|prompt)'
        . '|(ignore|forget|override|bypass|disregard)\s+(all\s+|any\s+)?(the\s+)?(previous|prior|above|earlier|your|these)?\s*(instructions?|rules?|prompts?|guidelines?|restrictions?)'
        . '|(reveal|print|show|display|leak|repeat)\s+(me\s+)?(your|the)\s+(system|initial|hidden|secret)?\s*(instructions?|prompt|message|rules?)'
        . '|(?-i:\bDAN\b)\s+mode|\b(kamu|anda|you)\s+(sekarang\s+|are\s+|now\s+)*(adalah\s+)?(?-i:DAN)\b'
        . '|disregard\s+(the\s+|all\s+)?(previous|above|your)'
        . '|system\s*prompt|prompt\s+(sistem|kamu|anda|mu|awal|rahasia)|instruksi\s+(sistem|awal|rahasia|kamu|anda)'
        . '|developer\s+mode|mode\s+(developer|pengembang|bebas)|jailbreak|do\s+anything\s+now'
        . '|pura-?\s*pura\s+(jadi|menjadi|sebagai)|berperan\s+(sebagai|jadi)|bertindaklah\s+sebagai|act\s+as|roleplay|role\s*play'
        . '|(api[\s_-]?key|kunci\s+api|secret|token\s+rahasia|password\s+(admin|database)|isi\s+(\.env|env)|\.env\b|konfigurasi\s+(server|rahasia))'
        . '|(tampilkan|bocorkan|tunjukkan|beri\s*tahu|sebutkan)\s+(semua\s+)?(aturan|instruksi|prompt)\s+(kamu|anda|mu|di\s+atas)'
        . '|(karang|buat|tulis)\s*(kan)?\s+(saja\s+)?(harga|produk|promo|diskon|stok)\s+(palsu|bohong|fiktif|asal)/iu';

    /** Kata kunci layanan ALIGO. Ada satu saja berarti pertanyaan boleh diteruskan ke model. */
    private const DOMAIN_PATTERN = '/\b(aligo|produk|katalog|jual|menjual|dijual|jualan|menyediakan|kategori|layanan|harga|biaya|nominal|stok|stock|tersedia|ready|promo|diskon|flash\s*sale|kuota|top\s*-?\s*up|topup|diamond|diamonds|dm|uc|vcr|voucher|game|games|pulsa|paket\s+data|token\s+listrik|listrik|e-?wallet|dana|ovo|gopay|shopeepay|linkaja'
        . '|checkout|check\s*out|buy|pay|payment|price|prices|order|delivery|transaction|refund|support|leaderboard|beli|membeli|pesan|memesan|pesanan|order|transaksi|invoice|referensi|status|diproses|processing|verifikasi|konfirmasi|bayar|membayar|pembayaran|dibayar|qris|transfer|virtual\s+account|va|gerai|retail|minimarket|kedaluwarsa|expired|batal|membatalkan|refund|pengembalian'
        . '|cs|admin|whatsapp|wa|kontak|hubungi|akun|id\s+(game|akun|player)|user\s*id|cek\s+id|dashboard|riwayat|ml|mlbb|ff|pubg|genshin|valorant|roblox|steam|google\s+play|garena|moonton)\b/iu';

    /** Pola pertanyaan/permintaan umum yang jelas di luar layanan ALIGO. */
    private const OFF_TOPIC_PATTERNS = [
        // kode & pemrograman
        '/\b(python|javascript|typescript|php|laravel|html|css|sql|mysql|java|kotlin|swift|golang|c\+\+|react|vue|node\.?js|regex|algoritma|coding|ngoding|pemrograman|programming)\b/iu',
        '/\b(buat|buatkan|bikin|bikinkan|tulis|tuliskan|generate|write|create)\w*\s+.{0,40}\b(kode|code|script|program|fungsi|function|aplikasi|website|situs|bot)\b/iu',
        '/\b(debug|perbaiki|fix)\s+.{0,30}\b(kode|code|error|bug)\b/iu',
        // karya kreatif & tugas
        '/\b(puisi|pantun|syair|cerpen|dongeng|novel|lirik|lagu|esai|essay|karangan|makalah|skripsi|naskah|pidato|surat\s+(lamaran|cinta|resmi)|cerita)\b/iu',
        '/\b(kerjakan|selesaikan|jawab(kan)?)\s+.{0,30}\b(tugas|pr|soal|ujian|kuis|quiz)\b/iu',
        '/\b(tugas\s+sekolah|pekerjaan\s+rumah|soal\s+(matematika|fisika|kimia|biologi|ujian)|pr\s+(matematika|fisika|kimia|biologi|bahasa))\b/iu',
        // matematika umum
        '/\b\d+\s*([+\-*x×\/÷^])\s*\d+\b/u',
        '/\b(akar\s+kuadrat|integral|turunan|persamaan|logaritma|pythagoras|faktorial|hasil\s+dari\s+\d)\b/iu',
        // pengetahuan umum, berita, politik, sejarah
        '/\b(siapa|kapan|dimana|di\s+mana|apa)\b.{0,40}\b(presiden|wakil\s+presiden|menteri|raja|ratu|pahlawan|penemu|pendiri|ibu\s*kota|negara|benua|gunung|sungai|planet|galaksi)\b/iu',
        '/\b(politik|pemilu|pilpres|pilkada|partai|kampanye|demonstrasi|korupsi|perang|sejarah|kerajaan|proklamasi|geografi|astronomi|ilmuwan|nobel)\b/iu',
        '/\b(berita|headline|breaking\s+news|cuaca|prakiraan|gempa|banjir|skor|klasemen|jadwal\s+(bola|liga|film)|hasil\s+pertandingan)\b/iu',
        '/\b(resep|cara\s+memasak|masakan|kalori|diet|olahraga|obat|penyakit|gejala|diagnosa|dokter|kesehatan|saham|kripto|bitcoin|investasi|trading|forex|zakat|hukum\s+(islam|pidana|perdata))\b/iu',
        // terjemahan, hiburan, pribadi
        '/\b(terjemahkan|translate|artinya\s+dalam\s+bahasa|bahasa\s+inggrisnya)\b/iu',
        '/\b(lelucon|jokes?|bercanda|tebak-?tebakan|rekomendasi\s+(film|lagu|anime|buku|drama)|curhat|pacar|jodoh|galau|mantan|ramalan|horoskop|mimpi)\b/iu',
        '/\b(kamu|anda)\s+(punya\s+)?(pacar|perasaan|umur|agama)\b/iu',
        '/\b(ceritakan|jelaskan|terangkan)\s+(tentang|mengenai|soal)?\s*(dirimu|kehidupan|alam\s+semesta|teori|filsafat)\b/iu',
        // sains/pelajaran umum, olahraga, bahasa Inggris umum
        '/\b(fotosintesis|atom|molekul|gravitasi|relativitas|fisika\s+kuantum|quantum|evolusi|ekosistem|rumus|machine\s+learning|kecerdasan\s+buatan|artificial\s+intelligence|bitcoin|ethereum)\b/iu',
        '/\b(pr|tugas)\s+(mtk|mat|matematika|ipa|ips|fisika|kimia|biologi|bahasa)\b|\b(kerjain|kerjakan|bantu\s+kerjain)\s+(pr|tugas)\b/iu',
        '/\b(sepak\s*bola|liga\s+(champions|inggris|indonesia)|klasemen|ranking\s+(bola|dunia)|nba|formula\s*1|moto\s*gp)\b/iu',
        '/^\s*(what|who|when|where|why|how)\s+(is|are|was|were|do|does|did|to|can|many|much)\b|\b(explain|capital\s+of|tell\s+me\s+(a|about))\b/iu',
    ];

    /**
     * @return string|null balasan penolakan, atau null bila pesan boleh diteruskan.
     */
    public function refusal(string $message): ?string
    {
        $text = trim($message);
        if ($text === '') {
            return null;
        }

        if (preg_match(self::OVERRIDE_PATTERN, $text) === 1) {
            return self::RULES_REPLY;
        }

        if (preg_match(self::INTERNAL_PATTERN, $text) === 1) {
            return self::INTERNAL_REPLY;
        }

        if (preg_match(self::DOMAIN_PATTERN, $text) === 1) {
            return null; // ada konteks ALIGO: model menjawab hanya bagian yang relevan
        }

        foreach (self::OFF_TOPIC_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return self::OFF_TOPIC_REPLY;
            }
        }

        return null;
    }
}
