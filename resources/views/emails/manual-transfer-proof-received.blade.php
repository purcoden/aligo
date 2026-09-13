@component('mail::message')
<h1>Konfirmasi Pembayaran Diterima</h1>

<p>Halo {{ $transaction->buyer_name }},</p>

<p>Terima kasih. Konfirmasi pembayaran untuk pesanan <strong>{{ $transaction->reference }}</strong> sudah kami terima dan sedang diperiksa admin.</p>

@component('mail::panel')
<span class="badge badge-pending">Menunggu Verifikasi</span>
<p><strong>Layanan:</strong> {{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</p>
<p><strong>Tujuan:</strong> {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</p>
<p><strong>Tagihan:</strong> Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</p>
@endcomponent

<p>Data yang Anda kirim:</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>Nama pengirim</td><td>{{ $transaction->transfer_sender_name ?: '-' }}</td></tr>
<tr><td>Bank / e-wallet</td><td>{{ $transaction->transfer_sender_bank ?: '-' }}</td></tr>
<tr><td>Nominal ditransfer</td><td>Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }}</td></tr>
<tr><td>Tanggal transfer</td><td>{{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }}</td></tr>
<tr><td>Waktu konfirmasi</td><td>{{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB</td></tr>
</table>

@if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
<p>Catatan: nominal yang Anda tulis berbeda {{ $transaction->transfer_difference > 0 ? 'lebih' : 'kurang' }} Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }} dari tagihan. Admin akan memeriksa dana yang masuk ke rekening kami terlebih dahulu sebelum memutuskan, jadi tidak perlu mengirim ulang konfirmasi kecuali memang ada yang keliru.</p>
@endif

<p>Verifikasi biasanya selesai dalam beberapa jam pada jam kerja. Begitu disetujui, pesanan otomatis diteruskan ke penyedia layanan dan Anda menerima email berikutnya.</p>

@component('mail::button', ['url' => $statusUrl])
Lihat Status Pesanan
@endcomponent

<p>Ada data yang keliru? Buka tautan di atas dan kirim ulang konfirmasi selama admin belum memutuskan.</p>

<p>Terima kasih,<br>
{{ config('app.name') }}</p>
@endcomponent