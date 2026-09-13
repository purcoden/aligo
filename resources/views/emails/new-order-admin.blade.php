@component('mail::message')
<h1>Order Baru Masuk</h1>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Pelanggan</td><td>{{ $transaction->buyer_name }}</td></tr>
<tr><td>Email</td><td>{{ $transaction->customer_email ?: '-' }}</td></tr>
<tr><td>WhatsApp</td><td>{{ $transaction->customer_phone ?: '-' }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }})</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Harga produk</td><td>Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td></tr>
@if ($transaction->payment_fee > 0)
<tr><td>Biaya layanan</td><td>Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }}</td></tr>
@endif
<tr><td>Total</td><td><strong>Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</strong></td></tr>
<tr><td>Kanal</td><td>{{ $transaction->channel === 'web' ? 'Storefront' : 'Input Admin' }}</td></tr>
<tr><td>Metode Bayar</td><td>{{ $transaction->payment_group ? ucwords(str_replace('_', ' ', $transaction->payment_group)) : ($transaction->payment_gateway ?: '-') }}</td></tr>
<tr><td>Status Bayar</td><td>{{ $transaction->payment_status }}</td></tr>
@if ($transaction->payment_group === \App\Models\VipTransaction::GROUP_MANUAL_TRANSFER && $transaction->manualTransferAccount)
<tr><td>Rekening Tujuan</td><td>{{ $transaction->manualTransferAccount->bank_name }} — {{ $transaction->manualTransferAccount->account_number }}</td></tr>
@endif
</table>

@if ($transaction->payment_group === \App\Models\VipTransaction::GROUP_MANUAL_TRANSFER)
<p>Pesanan ini dibayar lewat transfer manual, jadi belum ada konfirmasi otomatis dari sistem pembayaran. Pelanggan perlu mengirim bukti transfer terlebih dahulu, dan pesanan baru diteruskan ke penyedia layanan setelah Anda menyetujui buktinya di panel. Notifikasi baru akan masuk begitu bukti transfer dikirim pelanggan.</p>
@else
<p>Pesanan ini {{ $transaction->payment_status === 'unpaid' ? 'masih menunggu pembayaran dari pelanggan' : 'sudah tercatat lunas' }}.</p>
@endif

@component('mail::button', ['url' => route('transactions.index')])
Buka Panel Transaksi
@endcomponent

<p>{{ config('app.name') }}</p>
@endcomponent