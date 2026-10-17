# Live Chat AI ALIGO: akses data, keamanan, dan operasional

Prinsip: **model tidak pernah menyentuh database**. Semua data lewat tool di server dengan argumen yang divalidasi.
Tidak ada akun/email/OTP dan tidak ada tiket: pengecekan pesanan hanya lewat kode transaksi, dan masalah yang tidak
bisa diselesaikan diarahkan langsung ke kontak resmi CS (WhatsApp, `config('assistant.whatsapp.display')`).

## Alur satu pesan

1. `ScopeGuard` menolak upaya override aturan dan pertanyaan infrastruktur (tanpa model).
2. `PiiRedactor` menyamarkan email/HP/angka panjang/kunci pada pesan dan riwayat sebelum ke penyedia model.
3. `IntentClassifier` mendeteksi maksud (harga, katalog, cara pesan, pembayaran, status pesanan, refund, kendala top up,
   pembayaran bermasalah, kontak CS, legalitas/keamanan) dan menyisipkan PETUNJUK (teks tetap dari kode, bukan dari
   pesan pengguna) ke system prompt: maksud + alat yang sesuai. Pertanyaan lanjutan singkat mewarisi maksud pesan
   pengguna sebelumnya.
4. Model memanggil tool; data dibaca dari sumber resmi; jawaban dibersihkan dan diperiksa (prompt/istilah internal,
   harga tak berdasar data, batas kata).
5. **Jaring pengaman eskalasi**: untuk maksud yang butuh manusia (refund, pembayaran bermasalah, top up belum masuk,
   minta kontak) atau jawaban yang mengaku tidak dapat memastikan, jawaban dijamin memuat kontak resmi CS (ditambahkan
   bila model lupa; tidak digandakan bila sudah ada). Tidak ada tiket.

## Tool dan data yang boleh dibaca

| Tool | Data | Syarat |
|---|---|---|
| `list_catalog`, `lookup_product`, `list_payment_methods` | katalog, harga, Flash Sale, metode bayar aktif | publik |
| `check_order` | status dasar SATU transaksi: status, pembayaran, produk, jenis bayar, total, waktu | kode `ALG...` valid + rate limit per IP dan global |
| `order_requirements` | data wajib per produk (User ID, Zone/Server, nomor, email, link, jumlah), petunjuk resmi, pilihan Server, cek ID, langkah | publik; sumber sama dengan halaman produk (`ProductInputResolver` + `DataTujuanField` + preset `config/vipayment.php`) |
| `search_policy`, `get_sop` | `config/assistant_knowledge.php` (FAQ, refund, syarat, privasi, kontak, SOP CS) | publik |

Tidak pernah dikirim ke model: nama, email, HP, ID/Server tujuan, bukti bayar, catatan internal, alasan penolakan, harga
modal, id provider, `meta`, isi hasil pesanan (token/voucher), nomor rekening.

## Pencarian produk: persis vs mirip

`CatalogContext::resolve()` memberi nilai kecocokan nama. Nama utuh yang ada pada permintaan = *persis* (yang lebih panjang
menang: "Mobile Legends Adventure" mengalahkan "Mobile Legends"). Kandidat yang hanya *mirip*, kata permintaan yang tidak
ada pada nama produk ("Free Fire **Max**"), atau beberapa kandidat sama kuat menghasilkan `CATATAN PENCARIAN` pada hasil
tool: model wajib menyebut produk yang ditemukan, menjelaskan perbedaannya, dan meminta konfirmasi sebelum menyebut harga
atau data. Kecocokan jelas (nama utuh, singkatan seperti "ml", satu kata khas) tidak diberi catatan. Produk nonaktif,
"vilog", dan joki tidak pernah ikut.

## Konteks percakapan

Server tidak menyimpan percakapan. Browser mengirim ulang paling banyak 6 giliran terakhir (maks. 500 karakter per giliran;
`assistant.limits`). Di browser, riwayat disimpan di `sessionStorage` tab: kedaluwarsa 30 menit tanpa aktivitas,
maksimal 12 giliran, hilang saat tab ditutup, divalidasi saat dimuat (role dan panjang), dan aman bila storage diblokir.
Konteks yang menganggur di halaman yang sama juga berhenti dikirim setelah 30 menit.

## Privasi dan keamanan

- Isi percakapan tidak disimpan di server. Metrik per pesan (`assistant_events`): hasil, maksud (daftar tertutup), nama
  tool, latensi, status penyedia, jumlah penyamaran; tanpa isi pesan, IP, atau email. `assistant:prune-events`
  (harian 03:50, simpan 30 hari).
- Lapis keamanan lain: `ScopeGuard`, filter output (prompt/istilah internal/artefak teknis/harga tak berdasar), rate limit
  route dan global, batas panggilan tool per pesan.
- Persona CS: empati, langkah bernomor, tidak menjanjikan hasil. Jawaban maksimal 150 kata; nomor legalitas tidak pernah ditampilkan (hanya status terdaftar PSE Komdigi dan perizinan BKPM)
  (`assistant.limits.reply_words_support`); kalimat kontak CS dari jaring pengaman ditambahkan di luar batas itu.

## Pengujian

- `IntentClassifierTest`: korpus ~45 pertanyaan realistis (maksud dan eskalasi), prioritas, pertanyaan lanjutan, input aneh.
- `AssistantCatalogMatchTest`: nama mirip vs persis, ambigu, singkatan, produk tersembunyi, indeks cache lama.
- `AssistantScenarioTest`: pemilihan petunjuk/tool, eskalasi, anti-halusinasi harga, injeksi, ketidaktersediaan data, konteks.
- `AssistantOrderRequirementsTest`, `AssistantKnowledgeTest`, `AssistantSupportTest`, `tests/js/assistant-chat.test.js`.
- Keterbatasan: pilihan tool oleh model SUNGGUHAN tidak bisa diuji offline. Yang diuji adalah petunjuk yang
  mengarahkannya, hasil tool dari data resmi, dan jaring pengaman server yang tidak bergantung pada model. Disarankan
  uji manual berkala dengan model produksi memakai pertanyaan pada korpus di atas.

## Operasional

- Migrasi `2026_10_17_000200_create_assistant_events_table` (metrik; belum dijalankan di produksi). Env opsional:
  `ASSISTANT_METRICS_ENABLED`, `ASSISTANT_METRICS_RETENTION_DAYS`.
- Memperbarui kebijakan: ubah halaman publik **dan** entri di `config/assistant_knowledge.php`;
  `AssistantKnowledgeTest` menjaga tanggal dan fakta kunci tetap sinkron.
- Kualitas jawaban untuk produk bergantung pada data admin (`input_type`, `server_options`); produk yang belum dipetakan
  dijawab jujur sebagai belum dipetakan.

## Riwayat

Sempat ada tiket eskalasi, verifikasi email OTP, dan akses pesanan lewat akun/email (17 Okt 2026, tidak pernah
di-commit). Semuanya dihapus atas keputusan produk; `AssistantSupportTest` menjaga agar tidak muncul kembali.

## Menjalankan test lokal (PHP Windows tanpa driver SQLite aktif)

```
php -d memory_limit=2G -d extension_dir=C:/php/ext -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --filter=Assistant
node --test tests/js/*.test.js
```
