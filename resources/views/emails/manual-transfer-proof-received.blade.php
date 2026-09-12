@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-pending">✓</td>
<td class="status-text-cell">
<h1>Konfirmasi Diterima</h1>
<p>Bukti pembayaran Anda sedang diperiksa admin kami</p>
</td>
</tr>
</table>

Halo **{{ $transaction->buyer_name }}**,

Terima kasih. Konfirmasi pembayaran untuk pesanan **{{ $transaction->reference }}** telah kami terima dan sedang dalam proses verifikasi.

@component('mail::table')
| | |
|:--|--:|
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| **Tagihan** | Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }} |
@endcomponent

**Rincian konfirmasi yang Anda kirim:**

@component('mail::table')
| | |
|:--|--:|
| Nama pengirim | {{ $transaction->transfer_sender_name ?: '-' }} |
| Bank / e-wallet | {{ $transaction->transfer_sender_bank ?: '-' }} |
| Nominal ditransfer | Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }} |
| Tanggal transfer | {{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }} |
| Waktu konfirmasi | {{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB |
@endcomponent

@if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
<div class="notice-box">
<h3>Selisih Nominal Terdeteksi</h3>
<p>Nominal yang Anda konfirmasi tercatat {{ $transaction->transfer_difference > 0 ? 'lebih' : 'kurang' }} Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }} dari tagihan. Tim kami akan memeriksa mutasi rekening terlebih dahulu — Anda tidak perlu mengirim ulang konfirmasi kecuali memang terdapat kekeliruan data.</p>
</div>
@endif

Proses verifikasi umumnya selesai dalam beberapa jam pada jam kerja. Setelah disetujui, pesanan akan otomatis diteruskan ke penyedia layanan dan Anda akan menerima notifikasi berikutnya.

@component('mail::button', ['url' => $statusUrl, 'color' => 'primary'])
Lihat Status Pesanan
@endcomponent

Menemukan kesalahan pada data yang dikirim? Buka tautan di atas untuk mengirim ulang konfirmasi selama proses verifikasi belum selesai.

Salam hormat,<br>
Tim {{ config('app.name') }}
@endcomponent