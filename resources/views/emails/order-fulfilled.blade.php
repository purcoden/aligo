@component('mail::message')
@php $isSuccess = $transaction->status === 'success'; @endphp
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon {{ $isSuccess ? 'status-icon-success' : 'status-icon-pending' }}">{{ $isSuccess ? '✓' : '…' }}</td>
<td class="status-text-cell">
<h1>{{ $isSuccess ? 'Pesanan Berhasil Diselesaikan' : 'Pesanan Sedang Diproses' }}</h1>
<p>Terima kasih telah berbelanja di {{ config('app.name') }}</p>
</td>
</tr>
</table>

Halo **{{ $transaction->buyer_name }}**,

Pembayaran Anda telah kami terima dan pesanan sedang diproses ke penyedia layanan.

<div class="reference-box">
<span class="ref-label">No. Referensi</span>
<span class="ref-value">{{ $transaction->reference }}</span>
</div>

@component('mail::table')
| | |
|:--|--:|
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| **Jumlah Dibayar** | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
| **Status** | {{ $isSuccess ? 'Berhasil' : 'Sedang diproses' }} |
@endcomponent

@if (!$isSuccess)
Proses biasanya selesai dalam beberapa menit. Anda dapat memeriksa status terbaru kapan saja menggunakan nomor referensi di atas.
@else
Pesanan Anda telah berhasil diselesaikan. Terima kasih telah mempercayakan pembelian Anda kepada {{ config('app.name') }}.
@endif

Salam hormat,<br>
Tim {{ config('app.name') }}
@endcomponent