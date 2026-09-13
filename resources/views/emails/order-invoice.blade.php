@component('mail::message')
@php
    use App\Models\VipTransaction;

    $isManual = $transaction->payment_group === VipTransaction::GROUP_MANUAL_TRANSFER;
    $account  = $transaction->manualTransferAccount;
@endphp
# Tagihan Pesanan Anda

Halo {{ $transaction->buyer_name }},

Terima kasih sudah memesan di {{ config('app.name') }}. Pesanan Anda sudah kami catat dan menunggu pembayaran.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| Harga produk | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
@if ($transaction->payment_fee > 0)
| Biaya layanan | Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }} |
@endif
| **Total Bayar** | **Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}** |
@endcomponent

@if ($isManual && $account)
**Transfer ke rekening berikut:**

<div class="bank-box">
<p class="bank-name">{{ $account->bank_name }}</p>
<p class="bank-number">{{ $account->account_number }}</p>
<p class="bank-holder">a.n. {{ $account->account_holder }}</p>
</div>

<p class="amount-label">Nominal yang harus ditransfer</p>
<p class="amount-due">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</p>

Transfer **tepat** sejumlah di atas. Nominal yang berbeda memperlambat proses verifikasi karena tim kami perlu mengecek secara manual apakah dananya sudah benar-benar masuk.

@if ($transaction->payment_expired_at)
Selesaikan transfer dan konfirmasi sebelum **{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB**. Lewat dari itu pesanan ditutup otomatis dan Anda perlu memesan ulang.
@endif

@component('mail::button', ['url' => $payUrl])
Konfirmasi Pembayaran
@endcomponent

Setelah transfer, buka tautan di atas lalu isi nama pengirim, bank, nominal, tanggal transfer, dan unggah bukti transfernya. **Pesanan baru diproses setelah konfirmasi ini masuk dan diverifikasi tim kami** — transfer saja belum cukup, karena sistem belum bisa mengecek dana masuk secara otomatis.

Tidak punya akun? Tidak masalah. Halaman konfirmasi bisa dibuka tanpa login, atau lewat menu **Konfirmasi Bayar** di situs dengan nomor referensi di atas.
@else
@if ($transaction->payment_expired_at)
Selesaikan pembayaran sebelum **{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB**.
@endif

@component('mail::button', ['url' => $payUrl])
Lihat Instruksi Pembayaran
@endcomponent

Halaman di atas berisi nomor Virtual Account / kode QR / kode pembayaran sesuai metode yang Anda pilih saat checkout.

Pesanan akan diproses secara otomatis begitu pembayaran kami terima. Anda akan menerima email konfirmasi terpisah setelah itu.
@endif

Abaikan email ini bila Anda tidak merasa melakukan pemesanan.

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent