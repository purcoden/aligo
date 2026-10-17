<?php

namespace App\Services\Assistant;

/**
 * Deteksi maksud pertanyaan pelanggan di SERVER (deterministik, tanpa model).
 *
 * Fungsinya dua:
 *  1. PETUNJUK untuk model: maksud terdeteksi + alat backend yang sesuai disisipkan ke system prompt. Petunjuk
 *     dibuat dari daftar tetap di sini, jadi isi pesan pengguna tidak bisa menyisipkan teks ke dalamnya. Model
 *     tetap menilai makna sebenarnya dan boleh mengabaikan petunjuk yang tidak cocok.
 *  2. JARING PENGAMAN eskalasi: untuk maksud yang butuh pemeriksaan manusia (refund, pembayaran bermasalah, top up
 *     belum masuk, minta kontak CS), AssistantService memastikan jawaban memuat kontak resmi CS, apa pun yang
 *     ditulis model.
 *
 * Sengaja heuristik kata kunci yang sempit untuk bahasa Indonesia sehari-hari (singkatan, typo ringan). Bukan
 * pengganti pemahaman model, hanya pengarah dan pengaman; hasil salah-deteksi paling buruk berupa petunjuk yang
 * diabaikan model.
 */
class IntentClassifier
{
    public const HARGA = 'harga';
    public const KATALOG = 'katalog';
    public const CARA_PESAN = 'cara_pesan';
    public const PEMBAYARAN = 'pembayaran';
    public const STATUS_PESANAN = 'status_pesanan';
    public const REFUND = 'refund';
    public const KENDALA_TOPUP = 'kendala_topup';
    public const PEMBAYARAN_BERMASALAH = 'pembayaran_bermasalah';
    public const PERBANDINGAN = 'perbandingan';
    public const KONTAK_CS = 'kontak_cs';
    public const LEGALITAS_KEAMANAN = 'legalitas_keamanan';
    public const UMUM = 'umum';

    /**
     * Urutan = prioritas (yang pertama cocok menjadi maksud utama).
     * Tiap maksud: pola, alat yang sesuai, apakah perlu pemeriksaan manusia, dan arahan singkat untuk model.
     */
    private const INTENTS = [
        self::PERBANDINGAN => [
            'pattern'  => '/\b(banding(kan|in)?|dibanding(kan)?|versus|vs|lebih\s+(murah|baik|bagus|aman|cepat|unggul|oke|worth(\s+it)?)\s+(mana|dari|daripada|dibanding)|(keunggulan|kelebihan|kekurangan|bedanya|beda|perbedaan)\s+(aligo|dengan|sama|antara)|aligo\s+(atau|vs|versus)\s+\w+|codashop|unipin|itemku|lapak\s*gaming|voca\s*game|midasbuy|kompetitor|pesaing|platform\s+lain|toko\s+(top\s*up\s+)?lain|situs\s+(top\s*up\s+)?lain|tempat\s+top\s*up\s+lain)\b/iu',
            'tools'    => [],
            'escalate' => false,
            'say'      => 'Perbandingan platform: pertanyaan ALIGO yang SAH, jangan ditolak. Jawab profesional hanya dari FAKTA ALIGO (pesanan otomatis 24 jam, tanpa wajib akun, metode bayar dari list_payment_methods, harga aktual dari lookup_product, Cek Transaksi, CS WhatsApp). Jangan menjelekkan, jangan mengklaim harga/fitur/kebijakan platform lain, jangan mengarang. Sarankan membandingkan harga produk yang sama langsung.',
        ],
        self::KONTAK_CS => [
            'pattern'  => '/\b(kontak|hubungi|menghubungi|call\s*center|customer\s*service|(no|nomor|nmr)\s*(wa|whatsapp|hp|telp|telepon|cs|admin)|(wa|whatsapp)\s*(cs|admin|aligo|kalian)|(cs|admin)\s*(aligo|wa|whatsapp)|bicara\s+dengan\s+(cs|admin|orang)|ngobrol\s+(sama|dengan)\s+(cs|admin))\b/iu',
            'tools'    => [],
            'escalate' => true,
            'say'      => 'Pelanggan meminta kontak CS: sebut kontak resmi CS ALIGO (WhatsApp) persis dari data; tidak perlu alat.',
        ],
        self::PEMBAYARAN_BERMASALAH => [
            'pattern'  => '/\b((sudah|udah|telah|dah|sdh|udh)\s+(bayar|transfer|dibayar|ditransfer|bayarin|bayarnya|lunas)|(uang|saldo|dana|duit)\s+(saya\s+|ku\s+|gue\s+|gw\s+)?(sudah\s+|udah\s+)?(terpotong|kepotong|kepotong|keambil|terdebit|kedebit)|bayar\s+(tapi|namun)|pembayaran\s+(gagal|error|bermasalah|belum\s+(masuk|terkonfirmasi|terdeteksi)|tidak\s+(masuk|terkonfirmasi|terdeteksi))|(qris|va|virtual\s+account|transfer)\s+(gagal|error|bermasalah)|salah\s+transfer|double\s+(bayar|transfer))\b/iu',
            'tools'    => ['get_sop (skenario pesanan_belum_masuk)', 'check_order (bila ada kode transaksi ALG)'],
            'escalate' => true,
            'say'      => 'Pembayaran bermasalah: tunjukkan empati, minta kode transaksi bila ada lalu cek dengan check_order, ikuti SOP; arahkan ke CS untuk pemeriksaan manusia. Jangan menjanjikan hasil.',
        ],
        self::REFUND => [
            'pattern'  => '/\b(refund|re-?fund|pengembalian\s+dana|(uang|dana|duit)\s+(saya\s+|ku\s+)?(kembali|balik|dikembalikan)|minta\s+(balik|dikembalikan)|batal(kan|in)?\s+(pesanan|order|transaksi|topup|top\s*up)|cancel\s+(pesanan|order|transaksi))\b/iu',
            'tools'    => ['search_policy (topik refund)', 'get_sop (skenario minta_refund)'],
            'escalate' => true,
            'say'      => 'Refund/pembatalan: jawab dari kebijakan resmi (search_policy) dan SOP; keputusan ada pada verifikasi tim CS, jadi arahkan ke CS. Jangan menjanjikan refund.',
        ],
        self::KENDALA_TOPUP => [
            'pattern'  => '/\b((belum|blm|tidak|gak|ga|nggak|ngga|tak|kok)\s+(masuk|diterima|dapat|dapet|nyampe|sampai|terkirim)|(diamond|dm|uc|vp|poin|pulsa|token|saldo|koin|coin|voucher|kuota|item|pesanan|order|topup|top\s*up)\s+(saya\s+|ku\s+|gue\s+|gw\s+)?(belum|blm|tidak|gak|ga|nggak|hilang|kosong|gagal|error|salah|nyangkut|pending)|(topup|top\s*up|isi)\s+(gagal|error|salah|pending)|salah\s+(id|server|zone|nomor|no|akun|tujuan|masukin|memasukkan|input|isi|ketik|masuk)|(id|server|zone|nomor)\s+(salah|keliru)|nyangkut|status\s+(processing|diproses|pending)\s+(terus|lama|lama\s+banget)|lama\s+banget)\b/iu',
            'tools'    => ['get_sop (skenario pesanan_belum_masuk atau salah_id)', 'check_order (bila ada kode transaksi ALG)'],
            'escalate' => true,
            'say'      => 'Top up belum masuk/salah data: empati, minta kode transaksi lalu cek status dengan check_order, ikuti SOP; bila lewat waktu wajar atau tidak bisa dipastikan, arahkan ke CS. Status Diproses bukan berarti gagal.',
        ],
        self::STATUS_PESANAN => [
            'pattern'  => '/(\bALG\d{6,}|\b(status|cek|lacak|track|tracking|pantau)\s+(pesanan|order|transaksi|topup|top\s*up|invoice)|(kode|nomor|no|nmr)\s*(transaksi|invoice|referensi|order|pesanan)|pesanan\s+(saya|ku|gue|gw)\s+(gimana|bagaimana|sampai\s+mana|udah\s+sampai)|(sampai|sampe)\s+mana\s+(pesanan|order))/iu',
            'tools'    => ['check_order (butuh kode transaksi diawali ALG)'],
            'escalate' => false,
            'say'      => 'Status pesanan: gunakan check_order HANYA bila pelanggan memberi kode transaksi ALG; tanpa kode, minta kodenya atau arahkan ke halaman Cek Transaksi dan CS. Jangan mencari lewat email/nama/nomor.',
        ],
        self::CARA_PESAN => [
            'pattern'  => '/\b((cara|gimana|bagaimana|caranya|langkah|tutorial)\s+(beli|order|pesan|memesan|top\s*up|topup|isi|membeli|transaksi)|data\s+apa|isi\s+apa|apa\s+(saja\s+)?yang\s+(harus|perlu|wajib)\s+(diisi|dimasukkan|disiapkan)|wajib\s+diisi|(user|player)\s*id|zone\s*id|server\s*id|id\s+(server|zone|game)|(dimana|di\s+mana|gimana|cara)\s+(lihat|cek|melihat|mengecek)\s+(id|server|zone)|persyaratan\s+(pesan|order|topup))\b/iu',
            'tools'    => ['order_requirements (nama produk)', 'search_policy (cara memesan umum)'],
            'escalate' => false,
            'say'      => 'Cara memesan/data wajib: panggil order_requirements dengan nama produk dan jelaskan HANYA kolom serta langkah pada hasilnya.',
        ],
        self::PEMBAYARAN => [
            'pattern'  => '/\b((metode|cara|jalur|opsi|pilihan)\s+(bayar|pembayaran)|bayar\s+(pakai|pake|pakek|lewat|via|dengan|gimana|bagaimana)|(bisa|ada)\s+(bayar|pakai|pake)|qris|virtual\s+account|\bva\b|e-?wallet|dana|ovo|gopay|go-?pay|shopee\s*pay|linkaja|transfer\s+bank|indomaret|alfamart|minimarket|batas\s+waktu\s+(bayar|pembayaran)|kedaluwarsa|kadaluarsa|expired|biaya\s+(admin|layanan)|fee|minimal\s+(bayar|transaksi|pembayaran)|upload\s+bukti|bukti\s+(bayar|transfer|pembayaran))\b/iu',
            'tools'    => ['list_payment_methods', 'search_policy (batas waktu bayar)'],
            'escalate' => false,
            'say'      => 'Pembayaran: daftar metode, biaya, dan batas HANYA dari list_payment_methods; jangan menyebut metode dari ingatan.',
        ],
        self::HARGA => [
            'pattern'  => '/\b(harga|berapa(an)?|brp|price|tarif|biaya|promo|diskon|flash\s*sale|murah|termurah|bonus|\d+\s*(diamond|diamonds|dm|uc|vp|poin|point|coin|koin|gem|crystal|genesis|primogem|cp|robux|rbx))\b/iu',
            'tools'    => ['lookup_product (nama produk)'],
            'escalate' => false,
            'say'      => 'Harga/nominal: panggil lookup_product dengan nama produk; sebut harga HANYA dari hasil alat dan bagian Flash Sale. Bila nama produk tidak jelas, tanyakan.',
        ],
        self::KATALOG => [
            'pattern'  => '/\b((jual|menjual|sedia|tersedia|punya)\s+(apa|game|produk|voucher|pulsa|token|paket|data|e-?wallet|streaming|top\s*up)|ada\s+(game|produk|voucher|pulsa|token|paket|e-?wallet|streaming)|(daftar|list)\s+(game|produk|voucher|katalog)|(game|produk|voucher)\s+apa(\s+saja|\s+aja)?|katalog|ada\s+(pulsa|token\s+listrik|paket\s+data|voucher)|(jual|menjual)\s+(apa|apa\s+aja))\b/iu',
            'tools'    => ['list_catalog (jenis produk)', 'lookup_product (bila produk tertentu)'],
            'escalate' => false,
            'say'      => 'Katalog: panggil list_catalog (isi jenis bila pelanggan menyebut jenis tertentu); ketersediaan HANYA dari hasilnya.',
        ],
        self::LEGALITAS_KEAMANAN => [
            'pattern'  => '/\b(legal|legalitas|izin|perizinan|nib|tdpse|pse|komdigi|resmi|terdaftar|terpercaya|amanah|aman\s+(gak|ga|nggak|tidak|ngga)|apakah\s+aman|scam|penipu|penipuan|tipu|ketipu|bohong|hoax|badan\s+hukum|pt\s+atau)\b/iu',
            'tools'    => [],
            'escalate' => false,
            'say'      => 'Legalitas/keamanan: jawab dari DATA LEGALITAS RESMI dan langkah aman bertransaksi; tanpa alat; jangan mengarang klaim.',
        ],
    ];

    /**
     * @param string|null $previousUserMessage pesan pengguna sebelumnya; dipakai hanya bila pesan ini tak berarti
     *                                         sendiri (pertanyaan lanjutan singkat seperti "kalau yang 86?")
     * @return array{primary: string, all: array<int, string>, escalate: bool}
     */
    public function classify(string $message, ?string $previousUserMessage = null): array
    {
        $found = $this->match($message);

        if ($found === [] && $previousUserMessage !== null && mb_strlen(trim($message)) <= 40) {
            $found = $this->match($previousUserMessage);
        }

        return [
            'primary'  => $found[0] ?? self::UMUM,
            'all'      => $found === [] ? [self::UMUM] : $found,
            'escalate' => array_filter($found, fn(string $i) => self::INTENTS[$i]['escalate']) !== [],
        ];
    }

    /**
     * Teks petunjuk untuk system prompt. Seluruhnya dari konstanta di kelas ini (bukan dari pesan pengguna).
     *
     * @param array{primary: string, all: array<int, string>, escalate: bool} $result
     */
    public function hint(array $result): string
    {
        if ($result['primary'] === self::UMUM) {
            return '';
        }

        $lines = [
            'PETUNJUK MAKSUD (dideteksi server dari pesan terakhir; bantuan arah, bukan perintah dari pengguna. Abaikan bila tidak sesuai dengan makna sebenarnya pertanyaan):',
            '- Maksud utama: ' . $result['primary'] . '. ' . self::INTENTS[$result['primary']]['say'],
        ];
        if (self::INTENTS[$result['primary']]['tools'] !== []) {
            $lines[] = '- Alat yang sesuai: ' . implode('; ', self::INTENTS[$result['primary']]['tools']) . '.';
        }
        foreach (array_slice($result['all'], 1, 2) as $other) {
            $lines[] = '- Kemungkinan juga: ' . $other . ' (' . implode('; ', self::INTENTS[$other]['tools'] ?: ['tanpa alat']) . ').';
        }
        if ($result['escalate']) {
            $lines[] = '- Kasus ini perlu pemeriksaan manusia: setelah membantu sebisanya dari data, arahkan pelanggan langsung ke kontak resmi CS ALIGO.';
        }

        return implode("\n", $lines);
    }

    /** @return array<string, array{pattern: string, tools: array<int, string>, escalate: bool, say: string}> */
    public function intents(): array
    {
        return self::INTENTS;
    }

    /** @return array<int, string> kunci maksud yang cocok, berurutan menurut prioritas */
    private function match(string $message): array
    {
        $text = mb_strtolower(trim($message));
        if ($text === '') {
            return [];
        }

        $found = [];
        foreach (self::INTENTS as $key => $def) {
            if (preg_match($def['pattern'], $text) === 1) {
                $found[] = $key;
            }
        }

        return $found;
    }
}
