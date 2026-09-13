@component('mail::message')
<h1>Saldo VIP Reseller Perlu Diisi</h1>

<p>Pesanan ini <strong>sudah dibayar pelanggan</strong> lewat Midtrans, tetapi belum bisa diteruskan ke VIP Reseller karena saldo reseller tidak mencukupi.</p>

<p>Pesanan sengaja dibiarkan berstatus <strong>pending</strong>, bukan gagal — begitu saldo diisi, tekan <strong>Kirim Ulang</strong> di modul Transaksi dan pesanan akan diproses seperti biasa. Pelanggan tidak menerima pemberitahuan apa pun soal ini.</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Pelanggan</td><td>{{ $transaction->customer_name ?: '-' }}</td></tr>
<tr><td>Email</td><td>{{ $transaction->customer_email ?: '-' }}</td></tr>
<tr><td>WhatsApp</td><td>{{ $transaction->customer_phone ?: '-' }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }})</td></tr>
<tr><td>Kode Layanan</td><td>{{ $transaction->service_code }}</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Sudah Dibayar Pelanggan</td><td>Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td></tr>
<tr><td>Modal Dibutuhkan</td><td><strong>Rp{{ number_format($transaction->cost_price, 0, ',', '.') }}</strong></td></tr>
</table>

@component('mail::panel')
<span class="badge badge-pending">Pesan Provider</span>
<p>{{ $reason }}</p>
@endcomponent

@component('mail::button', ['url' => route('transactions.show', $transaction)])
Buka Pesanan Ini
@endcomponent

<p>{{ config('app.name') }}</p>
@endcomponent