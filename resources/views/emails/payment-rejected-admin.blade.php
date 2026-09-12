@component('mail::message')
# [PERLU TINDAKAN] Tindakan Manual Diperlukan

Pelanggan sudah membayar lewat Midtrans, tetapi **VIP Reseller menolak pesanan ini**. Saldo tidak terpotong. Pesanan pelanggan menggantung dan butuh keputusan manual: coba kirim ulang setelah masalah teratasi, atau proses refund.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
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

@component('mail::button', ['url' => url('/transactions')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent
