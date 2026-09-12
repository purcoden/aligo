@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-success">✓</td>
<td class="status-text-cell">
<h1>Order Baru Masuk</h1>
<p>Pesanan baru telah tercatat pada sistem</p>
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
| Harga produk | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
@if ($transaction->payment_fee > 0)
| Biaya layanan | Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }} |
@endif
| **Total** | **Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}** |
| **Kanal** | {{ $transaction->channel === 'web' ? 'Storefront' : 'Input Admin' }} |
| **Metode Bayar** | {{ $transaction->payment_group ? ucwords(str_replace('_', ' ', $transaction->payment_group)) : ($transaction->payment_gateway ?: '-') }} |
| **Status Bayar** | {{ $transaction->payment_status }} |
@if ($transaction->payment_group === \App\Models\VipTransaction::GROUP_MANUAL_TRANSFER && $transaction->manualTransferAccount)
| **Rekening Tujuan** | {{ $transaction->manualTransferAccount->bank_name }} — {{ $transaction->manualTransferAccount->account_number }} |
@endif
@endcomponent

@if ($transaction->payment_group === \App\Models\VipTransaction::GROUP_MANUAL_TRANSFER)
<div class="notice-box">
<h3>Pembayaran Transfer Manual</h3>
<p>Metode pesanan ini adalah transfer manual — tidak ada webhook otomatis dari payment gateway. Pelanggan perlu mengonfirmasi pembayaran secara mandiri, dan Anda perlu menyetujuinya melalui panel sebelum pesanan diteruskan ke penyedia layanan. Notifikasi terpisah akan dikirim begitu konfirmasi pelanggan masuk.</p>
</div>
@else
Pesanan ini {{ $transaction->payment_status === 'unpaid' ? 'masih menunggu pembayaran dari pelanggan' : 'sudah tercatat lunas' }}.
@endif

@component('mail::button', ['url' => route('transactions.index'), 'color' => 'primary'])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent