@component('mail::message')
<h1>Pembayaran Lunas — Saldo VIP Reseller Terpotong</h1>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Pelanggan</td><td>{{ $transaction->buyer_name }}</td></tr>
<tr><td>Email</td><td>{{ $transaction->customer_email ?: '-' }}</td></tr>
<tr><td>WhatsApp</td><td>{{ $transaction->customer_phone ?: '-' }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }})</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Harga Jual</td><td>Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td></tr>
<tr><td>Harga Modal</td><td>Rp{{ number_format($transaction->cost_price, 0, ',', '.') }}</td></tr>
<tr><td>Profit</td><td><strong>Rp{{ number_format($transaction->profit, 0, ',', '.') }}</strong></td></tr>
<tr><td>ID Transaksi Provider</td><td>{{ $transaction->trx_id ?: '-' }}</td></tr>
<tr><td>Status Provider</td><td>{{ $transaction->status }}</td></tr>
<tr><td>Metode Bayar</td><td>{{ $transaction->payment_method ?: '-' }}</td></tr>
</table>

<p>Saldo VIP Reseller sudah terpotong sejumlah harga modal di atas untuk memproses pesanan ini.</p>

@component('mail::button', ['url' => url('/transactions')])
Buka Panel Transaksi
@endcomponent

<p>{{ config('app.name') }}</p>
@endcomponent