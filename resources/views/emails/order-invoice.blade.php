@component('mail::message')
@php
    use App\Models\VipTransaction;

    $isManual = $transaction->payment_group === VipTransaction::GROUP_MANUAL_TRANSFER;
    $account  = $transaction->manualTransferAccount;
@endphp
<h1>Tagihan Pesanan Anda</h1>

<p>Halo {{ $transaction->buyer_name }},</p>

<p>Terima kasih sudah memesan di {{ config('app.name') }}. Pesanan Anda sudah kami catat dan menunggu pembayaran.</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td></tr>
<tr><td>Tujuan</td><td>{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td></tr>
<tr><td>Harga produk</td><td>Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td></tr>
@if ($transaction->payment_fee > 0)
<tr><td>Biaya layanan</td><td>Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }}</td></tr>
@endif
<tr><td>Total Bayar</td><td><strong>Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</strong></td></tr>
</table>

@if ($isManual && $account)
<p><strong>Transfer ke rekening berikut:</strong></p>

<div class="bank-box">
<p class="bank-name">{{ $account->bank_name }}</p>
<p class="bank-number">{{ $account->account_number }}</p>
<p class="bank-holder">a.n. {{ $account->account_holder }}</p>
</div>

<p class="amount-label">Nominal yang harus ditransfer</p>
<p class="amount-due">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</p>

<p>Transfer <strong>tepat</strong> sejumlah di atas. Nominal yang berbeda memperlambat proses verifikasi karena tim kami perlu mengecek secara manual apakah dananya sudah benar-benar masuk.</p>

@if ($transaction->payment_expired_at)
<p>Selesaikan transfer dan konfirmasi sebelum <strong>{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</strong>. Lewat dari itu pesanan ditutup otomatis dan Anda perlu memesan ulang.</p>
@endif

@component('mail::button', ['url' => $payUrl])
Konfirmasi Pembayaran
@endcomponent

<p>Setelah transfer, buka tautan di atas lalu isi nama pengirim, bank, nominal, tanggal transfer, dan unggah bukti transfernya. <strong>Pesanan baru diproses setelah konfirmasi ini masuk dan diverifikasi tim kami</strong> — transfer saja belum cukup, karena sistem belum bisa mengecek dana masuk secara otomatis.</p>

<p>Tidak punya akun? Tidak masalah. Halaman konfirmasi bisa dibuka tanpa login, atau lewat menu <strong>Konfirmasi Bayar</strong> di situs dengan nomor referensi di atas.</p>
@else
@if ($transaction->payment_expired_at)
<p>Selesaikan pembayaran sebelum <strong>{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</strong>.</p>
@endif

@component('mail::button', ['url' => $payUrl])
Lihat Instruksi Pembayaran
@endcomponent

<p>Halaman di atas berisi nomor Virtual Account / kode QR / kode pembayaran sesuai metode yang Anda pilih saat checkout.</p>

<p>Pesanan akan diproses secara otomatis begitu pembayaran kami terima. Anda akan menerima email konfirmasi terpisah setelah itu.</p>
@endif

<p>Abaikan email ini bila Anda tidak merasa melakukan pemesanan.</p>

<p>Terima kasih,<br>
{{ config('app.name') }}</p>
@endcomponent