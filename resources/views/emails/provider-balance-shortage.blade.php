@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-pending">!</td>
<td class="status-text-cell">
<h1>Saldo VIP Reseller Perlu Diisi</h1>
<p>Pesanan tertahan karena saldo reseller tidak mencukupi</p>
</td>
</tr>
</table>

Pesanan ini **sudah dibayar oleh pelanggan** melalui Midtrans, tetapi belum dapat diteruskan ke VIP Reseller karena saldo reseller tidak mencukupi.

Pesanan sengaja dibiarkan berstatus **pending**, bukan gagal — setelah saldo diisi, tekan **Kirim Ulang** pada modul Transaksi dan pesanan akan diproses seperti biasa. Pelanggan tidak menerima pemberitahuan apa pun terkait hal ini.

<div class="reference-box">
<span class="ref-label">No. Referensi</span>
<span class="ref-value">{{ $transaction->reference }}</span>
</div>

@component('mail::table')
| | |
|:--|--:|
| **Pelanggan** | {{ $transaction->customer_name ?: '-' }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }}) |
| Kode Layanan | {{ $transaction->service_code }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| Sudah Dibayar Pelanggan | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
| **Modal Dibutuhkan** | **Rp{{ number_format($transaction->cost_price, 0, ',', '.') }}** |
@endcomponent

@component('mail::panel')
<span class="badge badge-pending">Pesan dari Provider</span>

{{ $reason }}
@endcomponent

@component('mail::button', ['url' => route('transactions.show', $transaction), 'color' => 'primary'])
Buka Pesanan Ini
@endcomponent

{{ config('app.name') }}
@endcomponent