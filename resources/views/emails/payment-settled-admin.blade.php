@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-success">✓</td>
<td class="status-text-cell">
<h1>Pembayaran Lunas</h1>
<p>Saldo VIP Reseller telah terpotong untuk pesanan ini</p>
</td>
</tr>
</table>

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
| Harga Jual | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
| Harga Modal | Rp{{ number_format($transaction->cost_price, 0, ',', '.') }} |
| **Profit** | **Rp{{ number_format($transaction->profit, 0, ',', '.') }}** |
| ID Transaksi Provider | {{ $transaction->trx_id ?: '-' }} |
| Status Provider | {{ $transaction->status }} |
| Metode Bayar | {{ $transaction->payment_method ?: '-' }} |
@endcomponent

Saldo VIP Reseller telah terpotong sejumlah harga modal di atas untuk memproses pesanan ini.

@component('mail::button', ['url' => url('/transactions'), 'color' => 'primary'])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent