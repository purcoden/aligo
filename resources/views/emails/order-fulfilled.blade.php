@component('mail::message')
# Pesanan Anda Sedang Diproses

Halo {{ $transaction->buyer_name }},

Pembayaran Anda sudah kami terima dan pesanan sedang diproses ke penyedia layanan.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| **Jumlah Dibayar** | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
| **Status** | {{ $transaction->status === 'success' ? 'Berhasil' : 'Sedang diproses' }} |
@endcomponent

@if ($transaction->status !== 'success')
Proses biasanya selesai dalam beberapa menit. Anda dapat memeriksa status terbaru kapan saja menggunakan nomor referensi di atas.
@else
Pesanan Anda telah berhasil diselesaikan. Terima kasih telah berbelanja di {{ config('app.name') }}.
@endif

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent