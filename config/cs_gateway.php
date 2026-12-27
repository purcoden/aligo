<?php

/*
|--------------------------------------------------------------------------
| ALIGO CS Gateway (Read-Only) Configuration
|--------------------------------------------------------------------------
|
| Satu-satunya jalur data resmi untuk AI Customer Service (Hermes / Local LLM).
| Fail-closed secara default: CS_GATEWAY_ENABLED=false dan token wajib >= 32
| karakter sebelum endpoint dapat diakses.
|
| DILARANG:
| - Menambahkan endpoint mutasi (refund, saldo, pembayaran, harga, seller,
|   fulfillment, atau tindakan finansial).
| - Mengekspos harga modal, margin, seller, saldo provider, kredensial, atau
|   hasil fulfillment rahasia (token/kode/akun/link mentah) melalui gateway ini.
*/

$rawAllowedIps = (string) env('CS_GATEWAY_ALLOWED_IPS', '127.0.0.1,::1');
$allowedIps = array_values(array_filter(array_map(
    static fn (string $ip): string => trim($ip),
    explode(',', $rawAllowedIps)
)));

return [

    'enabled' => (bool) env('CS_GATEWAY_ENABLED', false),

    // Wajib minimal 32 karakter acak berentropi tinggi (fail-closed bila kosong/terlalu pendek/berulang).
    'token' => (string) env('CS_GATEWAY_TOKEN', ''),
    'min_token_length' => 32,
    'min_token_unique_chars' => 10,

    // Default hanya loopback lokal (Hermes/Ollama pada host yang sama).
    'allowed_ips' => $allowedIps !== [] ? $allowedIps : ['127.0.0.1', '::1'],

    // Tolak seluruh request yang membawa header proxy/Cloudflare (CF-Ray,
    // CF-Connecting-IP, X-Forwarded-For, Forwarded, X-Real-IP) agar celah
    // IP spoofing melalui proxy publik tidak pernah dapat menembus allowlist.
    'reject_proxied_requests' => (bool) env('CS_GATEWAY_REJECT_PROXIED', true),

    // Batas ukuran body JSON (byte) untuk mencegah payload DoS.
    'max_body_bytes' => max(1024, (int) env('CS_GATEWAY_MAX_BODY_BYTES', 8192)),

    'log_channel' => env('CS_GATEWAY_LOG_CHANNEL', 'cs_gateway'),

    'rate_limits' => [
        'global_per_minute' => max(1, (int) env('CS_GATEWAY_RATE_LIMIT', 60)),
        'auth_failure_per_ip_per_minute' => max(1, (int) env('CS_GATEWAY_AUTH_FAIL_LIMIT', 20)),
        'order_lookup_per_ip_per_minute' => max(1, (int) env('CS_GATEWAY_ORDER_IP_LIMIT', 15)),
        'order_lookup_per_ref_per_minute' => max(1, (int) env('CS_GATEWAY_ORDER_REF_LIMIT', 10)),
    ],

    'catalog' => [
        'max_categories' => 25,
        'max_items_per_category' => 50,
    ],

    // Disinkronkan dari resources/views/store/legal/contact.blade.php & config/storefront.php.
    'support' => [
        'assistant_name' => 'Asisten Virtual ALIGO',
        'automated_order_hours' => '24 jam setiap hari (termasuk hari libur)',
        'ai_service_hours' => '24 jam setiap hari (untuk pertanyaan informatif)',
        'admin_operational_hours' => '08:00–23:00 WIB setiap hari',
        'admin_response_estimate' => '±5–15 menit pada jam operasional Tim ALIGO',
        'after_hours_policy' => 'Di luar jam operasional Tim ALIGO (23:00–08:00 WIB), Asisten Virtual ALIGO tetap melayani pertanyaan informatif 24 jam. Permintaan yang memerlukan penanganan langsung akan dicatat untuk ditindaklanjuti oleh Tim ALIGO pada jam operasional (08:00–23:00 WIB).',
        'contact_page_path' => '/kontak',
        'invoice_check_path' => '/invoices',
        'payment_confirm_path' => '/konfirmasi-pembayaran',
        'refund_policy_path' => '/refund-policy',
        'faq_path' => '/faq',
    ],

    // Disinkronkan dari resources/views/store/legal/faq.blade.php (11 Q&A resmi).
    'faqs' => [
        [
            'id' => 'faq-01',
            'topic' => 'umum',
            'question' => 'Apa itu ALIGO?',
            'answer' => 'ALIGO adalah platform top up game dan voucher digital — diamond, UC, pulsa, paket data, token listrik, hingga voucher e-wallet dan produk digital sejenis. Pesanan diproses otomatis setelah pembayaran dikonfirmasi.',
        ],
        [
            'id' => 'faq-02',
            'topic' => 'umum',
            'question' => 'Apakah saya wajib membuat akun untuk bertransaksi?',
            'answer' => 'Tidak. Kamu bisa langsung memesan tanpa akun. Membuat akun ALIGO bersifat opsional, gunanya supaya kamu bisa melacak riwayat pesanan dan mengelola data pribadi lewat dashboard.',
        ],
        [
            'id' => 'faq-03',
            'topic' => 'umum',
            'question' => 'Apakah ALIGO buka 24 jam?',
            'answer' => 'Ya. Sistem pemesanan, pembayaran, dan layanan informasi otomatis melalui Asisten Virtual ALIGO berjalan 24 jam, termasuk hari libur. Untuk bantuan langsung melalui WhatsApp, Tim ALIGO tersedia setiap hari pukul 08:00–23:00 WIB dengan estimasi respons ±5–15 menit. Di luar jam tersebut, permintaan yang memerlukan penanganan langsung akan dicatat untuk ditindaklanjuti saat Tim ALIGO tersedia.',
        ],
        [
            'id' => 'faq-04',
            'topic' => 'pemesanan',
            'question' => 'Bagaimana cara memesan top up di ALIGO?',
            'answer' => 'Pilih produk yang kamu inginkan di halaman katalog aligo.id, masukkan ID akun/nomor tujuan (dan Server/Zone untuk game yang memerlukannya), pilih nominal, lalu selesaikan pembayaran. Pesanan diproses otomatis begitu pembayaran terkonfirmasi.',
        ],
        [
            'id' => 'faq-05',
            'topic' => 'pemesanan',
            'question' => 'Saya salah memasukkan ID akun atau Server, bagaimana?',
            'answer' => 'Untuk layanan yang mendukungnya, gunakan fitur cek ID otomatis sebelum menyelesaikan pesanan untuk memastikan data tujuanmu benar. Pesanan yang sudah berhasil diproses ke akun tujuan tidak dapat dibatalkan maupun di-refund, jadi selalu periksa ulang data sebelum membayar.',
        ],
        [
            'id' => 'faq-06',
            'topic' => 'pemesanan',
            'question' => 'Bisakah saya membatalkan pesanan yang sudah dibuat?',
            'answer' => 'Pesanan yang belum dibayar akan otomatis dibatalkan begitu tagihan kedaluwarsa tanpa biaya. Pesanan yang sudah dibayar dan diteruskan ke penyedia layanan tidak dapat dibatalkan karena produk langsung terkirim ke akun tujuan.',
        ],
        [
            'id' => 'faq-07',
            'topic' => 'pembayaran',
            'question' => 'Metode pembayaran apa saja yang tersedia?',
            'answer' => 'ALIGO mendukung QRIS, e-wallet, virtual account bank, pembayaran tunai lewat gerai retail (Alfamart/Indomaret), serta transfer bank manual sesuai kanal yang sedang aktif. Metode yang tersedia bisa berbeda tergantung nominal transaksi dan tampil otomatis saat checkout.',
        ],
        [
            'id' => 'faq-08',
            'topic' => 'pembayaran',
            'question' => 'Apakah ada batas waktu pembayaran?',
            'answer' => 'Ya, setiap tagihan memiliki batas waktu yang ditampilkan di halaman pembayaran. Kalau tagihan kedaluwarsa sebelum dibayar, tagihan otomatis dibatalkan dan kamu perlu membuat pesanan baru.',
        ],
        [
            'id' => 'faq-09',
            'topic' => 'pembayaran',
            'question' => 'Saya sudah bayar tapi pesanan belum masuk, apa yang harus dilakukan?',
            'answer' => 'Pantau status pesananmu di halaman Cek Transaksi (/invoices). Jika pembayaran memakai transfer manual/QRIS manual, pastikan bukti bayar sudah diunggah di halaman Konfirmasi Pembayaran (/konfirmasi-pembayaran). Bila status masih menunggu setelah pembayaran berhasil, hubungi admin resmi lewat WhatsApp dengan menyertakan nomor invoice.',
        ],
        [
            'id' => 'faq-10',
            'topic' => 'pengiriman',
            'question' => 'Berapa lama proses pesanan sampai ke akun saya?',
            'answer' => 'Pesanan diproses otomatis begitu pembayaran diterima dan terkonfirmasi. Dalam kondisi tertentu — misalnya volume transaksi tinggi atau gangguan pada penyedia layanan — proses dapat memakan waktu lebih lama dari biasanya.',
        ],
        [
            'id' => 'faq-11',
            'topic' => 'pengiriman',
            'question' => 'Bagaimana cara mengecek status pesanan saya?',
            'answer' => 'Buka halaman Cek Transaksi (/invoices) dan masukkan nomor referensi/invoice (disarankan beserta email pemesan untuk verifikasi). Pelanggan yang login juga bisa memantau seluruh riwayat lewat dashboard akun.',
        ],
    ],

    // Disinkronkan dari resources/views/store/legal/refund.blade.php (22 Des 2026) & terms.blade.php.
    'policies' => [
        'last_updated' => '2026-12-22',
        'automated_refund_allowed' => false,
        'automated_financial_action_allowed' => false,
        'refund' => [
            'summary' => 'ALIGO tidak menyediakan fitur refund otomatis mandiri. Setiap pengajuan refund diperiksa dan diverifikasi secara manual oleh admin ALIGO dengan mencocokkan nomor invoice, bukti pembayaran/mutasi, serta log status fulfillment dari penyedia layanan.',
            'eligible_cases' => [
                'Pembayaran terkonfirmasi lunas (PAID), tetapi pesanan gagal diproses secara permanen oleh sistem/mitra penyedia layanan (gangguan provider atau stok tidak tersedia) — pelanggan berhak mengajukan pemrosesan ulang atau pengembalian dana setelah verifikasi admin.',
                'Pembayaran ganda akibat gangguan teknis jalur pembayaran pada satu pesanan yang sama (wajib melampirkan bukti mutasi/pembayaran untuk verifikasi pengembalian kelebihan dana).',
            ],
            'non_eligible_cases' => [
                'Pesanan telah berstatus berhasil (SUCCESS) dan terkirim sesuai data pada invoice.',
                'Kesalahan pengisian ID game, Zone/Server, atau nomor tujuan oleh pelanggan.',
                'Perubahan keputusan pelanggan setelah pembayaran terkonfirmasi.',
                'Pembatasan, pemblokiran, atau sanksi pada akun game/penerima oleh penerbit setelah produk berhasil dikirim.',
                'Pengajuan tanpa bukti transaksi atau nomor invoice yang dapat diverifikasi.',
            ],
            'pending_or_processing_rule' => 'Transaksi berstatus WAITING atau PROCESSING belum dapat diputuskan refund-nya sebelum status final dari penyedia layanan diterima, guna mencegah pengiriman ganda dan refund ganda bersamaan.',
            'payout_mechanism' => 'Bila pengajuan disetujui setelah verifikasi manual, pengembalian dana diproses manual oleh admin ke rekening bank atau e-wallet pelanggan yang sesuai dengan data pemesan/pengirim.',
        ],
        'cancellation' => [
            'unpaid' => 'Pesanan berstatus UNPAID akan otomatis dibatalkan/kedaluwarsa bila melewati batas waktu pembayaran tanpa biaya apa pun.',
            'paid' => 'Pesanan yang sudah lunas dan telah diteruskan ke penyedia layanan tidak dapat dibatalkan sepihak oleh pelanggan.',
            'manual_rejected' => 'Pembayaran manual/QRIS manual yang ditolak admin karena bukti tidak valid atau dana tidak masuk akan dibatalkan tanpa pemrosesan produk.',
        ],
        'order_verification_policy' => [
            'ownership_required' => true,
            'accepted_proofs' => ['email pemesan lengkap yang digunakan saat checkout', 'nomor WhatsApp pemesan lengkap yang digunakan saat checkout'],
            'secret_delivery_rule' => 'Token PLN, kode voucher, akun akses, dan tautan aktivasi tidak pernah dikirimkan lewat Asisten Virtual ALIGO. Pelanggan diarahkan membuka email konfirmasi atau halaman detail pesanan terverifikasi di aligo.id.',
        ],
    ],

    // Playbook read-only penanganan komplain untuk AI CS (tanpa tindakan finansial).
    'complaint_playbooks' => [
        'order_not_received' => [
            'title' => 'Produk Belum Masuk Setelah Transaksi',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Pastikan nomor invoice dan status pesanan sudah diperiksa terlebih dahulu.',
                'Jika status pesanan sudah Berhasil (SUCCESS), lakukan re-login pada aplikasi atau game tujuan terlebih dahulu.',
                'Jika item tetap belum masuk, hubungi admin resmi ALIGO via WhatsApp dengan melampirkan nomor invoice dan tangkapan layar riwayat/saldo akun.',
            ],
            'required_escalation_data' => ['nomor_invoice', 'tangkapan_layar_akun_atau_riwayat'],
            'escalation_required' => true,
        ],
        'payment_not_verified' => [
            'title' => 'Sudah Bayar Tetapi Status Masih Menunggu',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Periksa status terbaru di halaman Cek Transaksi (/invoices).',
                'Untuk pembayaran Transfer Bank Manual atau QRIS Manual, pastikan bukti bayar sudah diunggah melalui halaman Konfirmasi Pembayaran (/konfirmasi-pembayaran).',
                'Jika pembayaran otomatis (QRIS/VA/E-Wallet/Retail) belum terkonfirmasi, siapkan nomor invoice dan bukti transfer/debit lalu hubungi admin via WhatsApp untuk sinkronisasi manual.',
            ],
            'required_escalation_data' => ['nomor_invoice', 'bukti_pembayaran', 'metode_dan_waktu_transfer'],
            'escalation_required' => true,
        ],
        'wrong_target_id' => [
            'title' => 'Kesalahan Input ID Game / Zone / Nomor Tujuan',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Sesuai Kebijakan Refund ALIGO Pasal 6 dan Pasal 12, kesalahan pengisian ID game, Zone/Server, atau nomor tujuan berada di luar tanggung jawab ALIGO dan tidak memenuhi syarat refund bila produk telah berhasil terkirim.',
                'Bila pesanan masih belum dibayar (UNPAID), abaikan tagihan hingga kedaluwarsa otomatis lalu buat pesanan baru dengan data tujuan yang benar.',
                'Bila sudah dibayar dan ingin memastikan status final pengiriman, kirimkan nomor invoice ke admin resmi ALIGO via WhatsApp (tanpa jaminan refund).',
            ],
            'required_escalation_data' => ['nomor_invoice', 'kronologi_singkat'],
            'escalation_required' => true,
        ],
        'order_failed' => [
            'title' => 'Pesanan Gagal Setelah Pembayaran Lunas',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Bila pembayaran telah lunas (PAID) namun pesanan berstatus Gagal permanen karena gangguan provider atau stok habis, Anda berhak mengajukan pemrosesan ulang atau pengembalian dana sesuai Kebijakan Refund Pasal 3.',
                'Pengajuan diproses melalui verifikasi manual Tim ALIGO, bukan refund otomatis.',
                'Hubungi admin resmi ALIGO via WhatsApp dengan menyertakan nomor invoice dan bukti pembayaran.',
            ],
            'required_escalation_data' => ['nomor_invoice', 'bukti_pembayaran', 'pilihan_proses_ulang_atau_refund'],
            'escalation_required' => true,
        ],
        'double_payment' => [
            'title' => 'Indikasi Pembayaran Ganda',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Bila terjadi pendebitan dana lebih dari satu kali untuk satu pesanan yang sama akibat gangguan teknis jalur pembayaran, kelebihan dana dapat diajukan untuk diverifikasi dan dikembalikan (Kebijakan Refund Pasal 7).',
                'Siapkan nomor invoice serta bukti mutasi/debit kedua transaksi.',
                'Hubungi admin resmi ALIGO via WhatsApp untuk verifikasi manual.',
            ],
            'required_escalation_data' => ['nomor_invoice', 'bukti_mutasi_pembayaran_ganda'],
            'escalation_required' => true,
        ],
        'delivery_result_missing' => [
            'title' => 'Token PLN / Kode Voucher / Akses Belum Terlihat',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Periksa kotak masuk dan folder spam email yang digunakan saat checkout untuk email konfirmasi ALIGO.',
                'Buka halaman detail pesanan (/pembayaran/{reference}) lalu lakukan verifikasi kepemilikan dengan email atau nomor WhatsApp pemesan.',
                'Demi keamanan, Asisten Virtual ALIGO tidak dapat menampilkan token, kode voucher, atau kata sandi akun. Jika hasil tetap tidak ditemukan, hubungi admin resmi ALIGO via WhatsApp dengan nomor invoice.',
            ],
            'required_escalation_data' => ['nomor_invoice', 'email_atau_nomor_wa_pemesan'],
            'escalation_required' => true,
        ],
        'general' => [
            'title' => 'Bantuan & Eskalasi Umum',
            'automated_refund_allowed' => false,
            'customer_steps' => [
                'Siapkan nomor invoice (jika terkait transaksi) dan kronologi singkat kendala Anda.',
                'Hubungi Tim ALIGO melalui WhatsApp atau halaman Kontak (/kontak) pada jam operasional 08:00–23:00 WIB setiap hari.',
                'Di luar jam operasional Tim ALIGO (23:00–08:00 WIB), Asisten Virtual ALIGO tetap melayani pertanyaan informatif 24 jam, sedangkan permintaan yang memerlukan penanganan langsung dicatat untuk ditindaklanjuti saat Tim ALIGO tersedia.',
            ],
            'required_escalation_data' => ['nomor_invoice_jika_ada', 'kronologi_singkat'],
            'escalation_required' => true,
        ],
    ],

];
