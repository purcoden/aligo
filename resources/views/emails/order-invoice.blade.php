@component('mail::message')
# Tagihan Pesanan Anda

Halo {{ $transaction->buyer_name }},

Terima kasih sudah memesan di ALIGO. Pesanan Anda sudah kami catat dan menunggu pembayaran.

@component('mail::panel')
**No. Referensi:** {{ $transaction->reference }}
**Layanan:** {{ $transaction->service_name }}
**Tujuan:** {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}
**Jumlah:** Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}
@if ($transaction->payment_expired_at)
**Bayar sebelum:** {{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB
@endif
@endcomponent

@if ($payUrl)
@component('mail::button', ['url' => $payUrl])
Selesaikan Pembayaran
@endcomponent
@endif

Pesanan akan diproses secara otomatis begitu pembayaran kami terima. Anda akan menerima email konfirmasi terpisah setelah itu.

Abaikan email ini bila Anda tidak merasa melakukan pemesanan.

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent
