# Customer Fulfillment Result — implementasi

Hasil pesanan yang boleh dilihat pelanggan setelah pembayaran lunas dan
fulfillment selesai (token, kode, akses, link, langkah lanjutan), tanpa pernah
menampilkan `vip_transactions.note` mentah. Rancangan lengkap dan pemetaan SKU:
[`customer-fulfillment-result-master-spec.md`](customer-fulfillment-result-master-spec.md).
Dokumen ini hanya merangkum apa yang **sudah dibangun**.

## Alur

```
Tripay lunas → OrderService::fulfill → provider
   ├─ respons order langsung `success` ─▶ OrderService::applyOrderResponse ─┐
   └─ webhook / polling ─▶ TransactionUpdater::apply ──────────────────────┤
                                                                            ▼
                    FulfillmentOutcome::recordSuccess (transaksi terkunci yang sama)
                    mapping (config) → extractor/parser → customer_fulfillment_results
                                                                            │
                     CustomerFulfillmentPresenter ◀─────────────────────────┘
                       ├─ /pembayaran/{ref}          halaman (Blade, server-render)
                       ├─ /pembayaran/{ref}/status   polling JSON (no-store)
                       ├─ Api\TransactionController  (tanpa note mentah)
                       └─ OrderStatusUpdatedMail     email cadangan (sumber sama)
```

## Jenis hasil

| Tipe | Isi untuk pelanggan | Sumber |
|---|---|---|
| `STATUS_ONLY` | "Pesanan berhasil diproses" + produk, tujuan (dimasker), waktu | status saja — **note tidak dibaca** |
| `TOKEN` | token besar + Salin, nama/tarif/daya/kWh | parser `TokenParser` (PLN) |
| `CODE` | satu/banyak kode + Salin | parser `CodeParser` (strict) |
| `LINK` | Buka Link + Salin Link | `LinkParser` (https saja, host allow-list) |
| `ACCESS` | akun, kata sandi (disembunyikan), ketentuan | `AccessParser` |
| `ASSISTED` | langkah berikutnya (teks ALIGO) + username/link login bila valid | guide config + `AssistedParser` |

## Mapping (source of truth)

`config/fulfillment_results.php`. Urutan: `sku_rules` → `categories` (id
`service_categories`) → `prepaid_meta_types` → fallback `STATUS_ONLY`.

- Tidak ada tebakan dari nama produk ("Voucher Telkomsel" tetap `STATUS_ONLY`).
- Joki, kode SKU `*VILOG*`, dan kategori tak dikenal selalu `STATUS_ONLY`.
- Menambah produk delivery baru = tambah entri kategori/aturan di config, lalu
  jalankan `php artisan fulfillment:check-mapping` (mendeteksi kategori hilang,
  berganti nama, atau kandidat voucher yang belum dipetakan).

## Default-deny

Parser mengembalikan `null` bila note tidak dikenali → baris hasil `state =
unparsed` (tanpa payload). Pelanggan melihat "Detail pesananmu sedang
disiapkan…", admin diperingatkan (`OrderAttention::RESULT_UNRECOGNIZED`,
tanpa isi note). Tidak ada jalur yang meneruskan note mentah; tes
`test_customer_facing_code_never_reads_the_raw_provider_note` menjaganya.

## Penyimpanan

Tabel `customer_fulfillment_results` (satu baris per transaksi, ditulis sekali,
`result_payload` terenkripsi dan `$hidden`). `vip_transactions.note` tetap ada
untuk admin/audit dan **tidak pernah** dikirim ke pelanggan.

Sumber note = payload provider yang sedang diproses, bukan `note` yang tersimpan
(bisa membawa pesan internal lama).

## Akses (`OrderAccess`)

Nomor referensi hanya membuka **status**. Hasil butuh salah satu:

1. login sebagai pemilik pesanan;
2. browser yang membuat pesanan (dicatat saat checkout);
3. tautan bertanda tangan dari email (`/pesanan/{ref}/akses`, 90 hari);
4. verifikasi email/nomor WhatsApp (`POST /pembayaran/{ref}/verifikasi`, dibatasi
   laju, jawaban gagal seragam).

Respons yang memuat hasil: `Cache-Control: no-store, private`.

## Frontend

`store/payment/partials/fulfillment.blade.php` (kartu per tipe, gaya ALIGO).
`payment-page.js` tetap polling setelah `paid` selama fulfillment
`pending/processing`, memuat ulang saat berubah, berhenti saat final atau setelah
`poll_max_minutes`, dengan backoff dan perilaku tab tersembunyi yang sama.

## Email

`OrderStatusUpdatedMail` merender blok hasil dari presenter yang sama plus tombol
"Lihat Hasil Pesanan" (signed URL). `FULFILLMENT_EMAIL_INCLUDE_SECRETS=false`
menghilangkan nilai token/kode/akun dari email (hanya tombol). Sukses langsung dari
respons order kini ikut mengirim email hasil.

## Konfigurasi (.env, opsional)

`FULFILLMENT_ACCESS_LINK_DAYS` (90), `FULFILLMENT_EMAIL_INCLUDE_SECRETS` (true),
`FULFILLMENT_POLL_MAX_MINUTES` (30).

## Uji

```
vendor/bin/phpunit tests/Unit/Fulfillment tests/Feature/Fulfillment
node tests/js/payment-polling.test.js
```

## Yang perlu divalidasi dengan sampel produksi

Parser `CODE` belum punya sampel `note` nyata; bentuk `ACCESS` dan `LINK`
mengikuti sampel CapCut/Canva yang dilaporkan. Format yang berbeda akan jatuh ke
`unparsed` (aman) dan muncul sebagai peringatan admin — sesuaikan parser
berdasarkan sampel tersebut.
