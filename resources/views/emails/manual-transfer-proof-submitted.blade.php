@component('mail::message')
# Konfirmasi Transfer Masuk — Perlu Diverifikasi

Pelanggan sudah mengonfirmasi pembayaran transfer manual. Cocokkan data di bawah dengan mutasi rekening, lalu setujui atau tolak lewat panel transaksi.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Pelanggan** | {{ $transaction->buyer_name }}{{ $transaction->customer_id ? '' : ' (tamu)' }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| **Rekening Tujuan** | {{ optional($transaction->manualTransferAccount)->bank_name }} — {{ optional($transaction->manualTransferAccount)->account_number }} |
| **Tagihan** | **Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}** |
@endcomponent

**Data yang diisi pelanggan:**

@component('mail::table')
| | |
|:--|--:|
| Nama pengirim | {{ $transaction->transfer_sender_name ?: '-' }} |
| Bank / e-wallet pengirim | {{ $transaction->transfer_sender_bank ?: '-' }} |
| Nominal ditransfer | **Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }}** |
| Tanggal transfer | {{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }} |
| Waktu konfirmasi | {{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB |
@endcomponent

@if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
@component('mail::panel')
<span class="badge badge-error">Selisih Nominal</span>

Nominal yang dikonfirmasi **{{ $transaction->transfer_difference > 0 ? 'LEBIH' : 'KURANG' }} Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }}** dari tagihan. Periksa mutasi sebelum menyetujui.
@endcomponent
@endif

@if (filled($transaction->transfer_note))
**Catatan pelanggan:** {{ $transaction->transfer_note }}
@endif

Bukti transfernya terlampir di panel — buka detail transaksi, gambar tampil di bagian Verifikasi.

@component('mail::button', ['url' => route('transactions.index')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent
