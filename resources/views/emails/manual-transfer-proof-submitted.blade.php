@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-pending">!</td>
<td class="status-text-cell">
<h1>Perlu Verifikasi Transfer</h1>
<p>Pelanggan telah mengonfirmasi pembayaran manual</p>
</td>
</tr>
</table>

Pelanggan telah mengonfirmasi pembayaran transfer manual. Cocokkan data berikut dengan mutasi rekening, kemudian setujui atau tolak melalui panel transaksi.

<div class="reference-box">
<span class="ref-label">No. Referensi</span>
<span class="ref-value">{{ $transaction->reference }}</span>
</div>

@component('mail::table')
| | |
|:--|--:|
| **Pelanggan** | {{ $transaction->buyer_name }}{{ $transaction->customer_id ? '' : ' (tamu)' }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| **Rekening Tujuan** | {{ optional($transaction->manualTransferAccount)->bank_name }} — {{ optional($transaction->manualTransferAccount)->account_number }} |
| **Tagihan** | **Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}** |
@endcomponent

**Data konfirmasi dari pelanggan:**

@component('mail::table')
| | |
|:--|--:|
| Nama pengirim | {{ $transaction->transfer_sender_name ?: '-' }} |
| Bank / e-wallet pengirim | {{ $transaction->transfer_sender_bank ?: '-' }} |
| Nominal ditransfer | **Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }}** |
| Tanggal transfer | {{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }} |
| Waktu konfirmasi | {{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB |
@endcomponent

@if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
@component('mail::panel')
<span class="badge badge-error">Selisih Nominal</span>

Nominal yang dikonfirmasi **{{ $transaction->transfer_difference > 0 ? 'LEBIH' : 'KURANG' }} Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }}** dari tagihan. Periksa mutasi rekening sebelum menyetujui.
@endcomponent
@endif

@if (filled($transaction->transfer_note))
**Catatan pelanggan:** {{ $transaction->transfer_note }}
@endif

Bukti transfer terlampir pada panel — buka detail transaksi untuk melihat gambar pada bagian Verifikasi.

@component('mail::button', ['url' => route('transactions.index'), 'color' => 'primary'])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent