@component('mail::message')
# Bukti Transfer Ditolak

Halo {{ $transaction->buyer_name }},

Mohon maaf, bukti transfer yang Anda kirim untuk pesanan berikut belum bisa kami verifikasi.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
@endcomponent

@component('mail::panel')
<span class="badge badge-error">Alasan Ditolak</span>

{{ $reason }}
@endcomponent

Pesanan ini kami batalkan. Bila Anda merasa ini keliru, atau sudah benar-benar mentransfer sejumlah yang diminta, silakan hubungi kami lewat WhatsApp dengan menyertakan nomor referensi di atas. Anda juga bisa melakukan pemesanan baru dan memilih ulang metode pembayaran.

@component('mail::button', ['url' => config('storefront.whatsapp.link')])
Hubungi Kami via WhatsApp
@endcomponent

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent
