@component('mail::message')
# Pembayaran Lunas — Saldo VIP Reseller Terpotong

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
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

Saldo VIP Reseller sudah terpotong sejumlah harga modal di atas untuk memproses pesanan ini.

@component('mail::button', ['url' => url('/transactions')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent
