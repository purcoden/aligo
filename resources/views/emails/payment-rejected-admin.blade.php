@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-error">!</td>
<td class="status-text-cell">
<h1>Tindakan Manual Diperlukan</h1>
<p>Pesanan ditolak provider meski pembayaran telah diterima</p>
</td>
</tr>
</table>

Pelanggan telah membayar melalui Midtrans, tetapi **VIP Reseller menolak pesanan ini**. Saldo tidak terpotong. Pesanan pelanggan menggantung dan membutuhkan keputusan manual: kirim ulang setelah masalah teratasi, atau proses pengembalian dana.

<div class="reference-box">
<span class="ref-label">No. Referensi</span>
<span class="ref-value">{{ $transaction->reference }}</span>
</div>

@component('mail::table')
| | |
|:--|--:|
| **Pelanggan** | {{ $transaction->buyer_name }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }}) |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| **Jumlah Dibayar Pelanggan** | **Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}** |
@endcomponent

@component('mail::panel')
<span class="badge badge-error">Alasan Penolakan Provider</span>

{{ $reason }}
@endcomponent

@component('mail::button', ['url' => url('/transactions'), 'color' => 'primary'])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent