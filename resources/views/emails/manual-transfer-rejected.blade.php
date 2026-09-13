@component('mail::message')
<h1>Bukti Transfer Ditolak</h1>

<p>Halo {{ $transaction->buyer_name }},</p>

<p>Mohon maaf, bukti transfer yang Anda kirim untuk pesanan berikut belum bisa kami verifikasi.</p>

<table class="data-wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr><td>No. Referensi</td><td>{{ $transaction->reference }}</td></tr>
<tr><td>Layanan</td><td>{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td></tr>
</table>

@component('mail::panel')
<span class="badge badge-error">Alasan Ditolak</span>
<p>{{ $reason }}</p>
@endcomponent

<p>Pesanan ini kami batalkan. Bila Anda merasa ini keliru, atau sudah benar-benar mentransfer sejumlah yang diminta, silakan hubungi kami lewat WhatsApp dengan menyertakan nomor referensi di atas. Anda juga bisa melakukan pemesanan baru dan memilih ulang metode pembayaran.</p>

@component('mail::button', ['url' => config('storefront.whatsapp.link')])
Hubungi Kami via WhatsApp
@endcomponent

<p>Terima kasih,<br>
{{ config('app.name') }}</p>
@endcomponent