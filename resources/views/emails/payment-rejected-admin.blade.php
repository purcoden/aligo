@component('mail::message')
<h1>Tindakan Manual Diperlukan</h1>

<p>Pelanggan sudah membayar lewat Midtrans, tetapi <strong>VIP Reseller menolak pesanan ini</strong>. Saldo tidak terpotong. Pesanan pelanggan menggantung dan butuh keputusan manual: coba kirim ulang setelah masalah teratasi, atau proses refund.</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Pelanggan</td><td>{{ $transaction->buyer_name }}</td></tr>
<tr><td>Email</td><td>{{ $transaction->customer_email ?: '-' }}</td></tr>
<tr><td>WhatsApp</td><td>{{ $transaction->customer_phone ?: '-' }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }})</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Jumlah Dibayar Pelanggan</td><td><strong>Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</strong></td></tr>
</table>

@component('mail::panel')
<span class="badge badge-error">Alasan Penolakan Provider</span>
<p>{{ $reason }}</p>
@endcomponent

@component('mail::button', ['url' => url('/transactions')])
Buka Panel Transaksi
@endcomponent

<p>{{ config('app.name') }}</p>
@endcomponent