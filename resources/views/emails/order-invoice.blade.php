@component('mail::message')
# Tagihan Pesanan Anda

Halo {{ $transaction->buyer_name }},

Terima kasih sudah memesan di ALIGO. Pesanan Anda sudah kami catat dan menunggu pembayaran.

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

@if ($transaction->payment_expired_at)
Selesaikan pembayaran sebelum **{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB**.
@endif

@component('mail::button', ['url' => $payUrl])
Lihat Instruksi Pembayaran
@endcomponent

Halaman di atas berisi nomor Virtual Account / kode QR / kode pembayaran / rekening tujuan sesuai metode yang Anda pilih saat checkout.

Pesanan akan diproses secara otomatis begitu pembayaran kami terima. Anda akan menerima email konfirmasi terpisah setelah itu.

Abaikan email ini bila Anda tidak merasa melakukan pemesanan.

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent
