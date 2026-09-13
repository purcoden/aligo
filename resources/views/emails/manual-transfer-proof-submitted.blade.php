@component('mail::message')
<h1>Konfirmasi Transfer Masuk — Perlu Diverifikasi</h1>

<p>Pelanggan sudah mengonfirmasi pembayaran transfer manual. Cocokkan data di bawah dengan mutasi rekening, lalu setujui atau tolak lewat panel transaksi.</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Pelanggan</td><td>{{ $transaction->buyer_name }}{{ $transaction->customer_id ? '' : ' (tamu)' }}</td></tr>
<tr><td>Email</td><td>{{ $transaction->customer_email ?: '-' }}</td></tr>
<tr><td>WhatsApp</td><td>{{ $transaction->customer_phone ?: '-' }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Rekening Tujuan</td><td>{{ optional($transaction->manualTransferAccount)->bank_name }} — {{ optional($transaction->manualTransferAccount)->account_number }}</td></tr>
<tr><td>Tagihan</td><td><strong>Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</strong></td></tr>
</table>

<p><strong>Data yang diisi pelanggan:</strong></p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>Nama pengirim</td><td>{{ $transaction->transfer_sender_name ?: '-' }}</td></tr>
<tr><td>Bank / e-wallet pengirim</td><td>{{ $transaction->transfer_sender_bank ?: '-' }}</td></tr>
<tr><td>Nominal ditransfer</td><td><strong>Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }}</strong></td></tr>
<tr><td>Tanggal transfer</td><td>{{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }}</td></tr>
<tr><td>Waktu konfirmasi</td><td>{{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB</td></tr>
</table>

@if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
@component('mail::panel')
<span class="badge badge-error">Selisih Nominal</span>
<p>Nominal yang dikonfirmasi <strong>{{ $transaction->transfer_difference > 0 ? 'LEBIH' : 'KURANG' }} Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }}</strong> dari tagihan. Periksa mutasi sebelum menyetujui.</p>
@endcomponent
@endif

@if (filled($transaction->transfer_note))
<p><strong>Catatan pelanggan:</strong> {{ $transaction->transfer_note }}</p>
@endif

<p>Bukti transfernya terlampir di panel — buka detail transaksi, gambar tampil di bagian Verifikasi.</p>

@component('mail::button', ['url' => route('transactions.index')])
Buka Panel Transaksi
@endcomponent

<p>{{ config('app.name') }}</p>
@endcomponent