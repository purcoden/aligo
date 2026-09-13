@component('mail::message')
<h1>Pesanan Anda Sedang Diproses</h1>

<p>Halo {{ $transaction->buyer_name }},</p>

<p>Pembayaran Anda sudah kami terima dan pesanan sedang diproses oleh sistem kami.</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Jumlah Dibayar</td><td>Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td></tr>
<tr><td>Status</td><td>{{ $transaction->status === 'success' ? 'Berhasil' : 'Sedang diproses' }}</td></tr>
</table>

@if ($transaction->status !== 'success')
<p>Proses biasanya selesai dalam beberapa menit. Anda dapat memeriksa status terbaru kapan saja menggunakan nomor referensi di atas.</p>
@else
<p>Pesanan Anda telah berhasil diselesaikan. Terima kasih telah berbelanja di {{ config('app.name') }}.</p>
@endif

<p>Terima kasih,<br>
{{ config('app.name') }}</p>
@endcomponent